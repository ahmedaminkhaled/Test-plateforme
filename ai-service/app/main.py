from fastapi import FastAPI, HTTPException
from pydantic import BaseModel
from typing import List, Optional, Dict, Any
import httpx
import os
import subprocess
import sys
import shutil
import traceback
from pathlib import Path
import re
from datetime import datetime, timezone
from threading import Lock
from urllib.parse import urlsplit
from app.generator import RAGPipeline, GenerationOutputError
from app.codegen import CodeGenerator, MODEL_NAME
from app.llm import LLMGenerationBusyError, LLMProviderUnavailableError
from app.ingest import index_status, knowledge_base_manifest, run_ingest

app = FastAPI(title="Testgen AI Test Automation Service", version="1.0.0")

rag_pipeline = None
code_gen = CodeGenerator()
knowledge_base_lock = Lock()
TEST_EXECUTION_TIMEOUT = max(1, int(os.getenv("TEST_EXECUTION_TIMEOUT", "75")))

@app.on_event("startup")
def startup_event():
    global rag_pipeline
    try:
        rag_pipeline = RAGPipeline()
        print("[*] RAG Pipeline initialized with ChromaDB.")
    except Exception as e:
        print(f"[!] Warning: RAG Pipeline initialization deferred: {e}")

class UserStoryPayload(BaseModel):
    id: str
    title: str
    story_text: Optional[str] = ""
    acceptance_criteria: Optional[List[str]] = []
    business_rules: Optional[List[str]] = []
    techniques: Optional[List[str]] = []
    model: Optional[str] = None
    case_count: Optional[int] = None
    replacement_context: Optional[str] = ""


def normalize_base_url(value: Any) -> str:
    """Accept a plain URL (or an accidentally pasted Markdown link) safely."""
    candidate = str(value or "http://localhost:8080").strip()
    markdown_link = re.fullmatch(r"\[([^\]]+)\]\([^)]*\)", candidate)
    if markdown_link:
        candidate = markdown_link.group(1).strip()
    parsed = urlsplit(candidate)
    if parsed.scheme not in {"http", "https"} or not parsed.netloc:
        raise HTTPException(
            status_code=422,
            detail="base_url must be an absolute http(s) URL, for example http://localhost:8080.",
        )
    return candidate.rstrip("/")

@app.get("/health")
def health():
    checks = {
        "llm": code_gen.llm.health(),
        "selenium": {"status": "ready" if shutil.which("google-chrome") or shutil.which("chromium") else "unavailable"},
    }

    overall = "ok" if all(item["status"] in {"ok", "ready"} for item in checks.values()) else "degraded"
    return {"status": overall, "service": "ai-service", "checks": checks}

@app.get("/models")
def models():
    try:
        return {"models": code_gen.llm.list_models(), "selected": MODEL_NAME, "provider": code_gen.llm.provider}
    except Exception as e:
        raise HTTPException(status_code=502, detail=f"Unable to fetch configured AI provider models: {e}")


@app.get("/knowledge-base")
def knowledge_base():
    """Expose the actual files and persistent-index status to the management UI."""
    try:
        return {
            "documents": knowledge_base_manifest(),
            "index": index_status(),
        }
    except Exception as error:
        raise HTTPException(status_code=500, detail=f"Unable to inspect the knowledge base: {error}") from error


@app.post("/knowledge-base/reingest")
def reingest_knowledge_base():
    """Rebuild Chroma and refresh the in-memory AI dependencies atomically."""
    global rag_pipeline, code_gen
    if not knowledge_base_lock.acquire(blocking=False):
        raise HTTPException(status_code=409, detail="Knowledge-base re-ingestion is already running.")

    try:
        result = run_ingest()
        new_pipeline = RAGPipeline() if result["documents"] else None
        new_code_generator = CodeGenerator()
        rag_pipeline = new_pipeline
        code_gen = new_code_generator
        return {
            **result,
            "message": "Knowledge base reset successfully." if not result["documents"] else "Knowledge base re-ingested and AI service reset successfully.",
            "ai_reset": {"rag_pipeline": "ready" if new_pipeline else "empty", "code_generator": "ready"},
        }
    except Exception as error:
        print(f"[!] Knowledge-base re-ingestion failed: {error}")
        raise HTTPException(status_code=500, detail=f"Knowledge-base re-ingestion failed: {error}") from error
    finally:
        knowledge_base_lock.release()

@app.post("/generate-test-cases")
def generate_test_cases(payload: UserStoryPayload):
    global rag_pipeline
    if rag_pipeline is None:
        try:
            rag_pipeline = RAGPipeline()
        except ValueError as error:
            raise HTTPException(status_code=409, detail="The knowledge base is empty. Add approved source documents before generating test cases.") from error
        
    try:
        story_dict = payload.model_dump()
        cases = rag_pipeline.generate_test_cases(
            user_story=story_dict,
            requested_techniques=payload.techniques,
            model=payload.model,
            case_count=payload.case_count,
            replacement_context=payload.replacement_context or "",
        )
        return {"count": len(cases), "test_cases": cases}
    except LLMGenerationBusyError as error:
        raise HTTPException(status_code=429, detail=str(error)) from error
    except LLMProviderUnavailableError as error:
        raise HTTPException(status_code=503, detail=str(error)) from error
    except GenerationOutputError as error:
        raise HTTPException(status_code=422, detail=str(error)) from error
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

@app.post("/generate-code")
def generate_code(test_case: Dict[str, Any]):
    try:
        filepath = code_gen.generate_selenium_test(test_case, test_case.pop("model", None))
        return {"status": "success", "file": filepath}
    except LLMGenerationBusyError as error:
        raise HTTPException(status_code=429, detail=str(error)) from error
    except LLMProviderUnavailableError as error:
        raise HTTPException(status_code=503, detail=str(error)) from error
    except ValueError as error:
        # The model answered, but its output is not a safe executable test.
        # This is a validation problem, not an outage of the AI service.
        print(f"[!] Code generation rejected for {test_case.get('id')}: {error}")
        raise HTTPException(status_code=422, detail=str(error)) from error
    except Exception as e:
        print(f"[!] Code generation failed for {test_case.get('id')}: {e}")
        traceback.print_exc()
        raise HTTPException(status_code=500, detail=str(e))


@app.post("/test-artifacts")
def test_artifacts(payload: Dict[str, Any]):
    """Report existing generated scripts so the backend can backfill legacy metadata."""
    requested_ids = payload.get("ids", [])
    if not isinstance(requested_ids, list):
        raise HTTPException(status_code=422, detail="ids must be an array of test-case IDs.")

    artifacts = []
    for test_case_id in requested_ids:
        if not isinstance(test_case_id, str) or not test_case_id.strip():
            continue
        filepath = code_gen.test_filepath(test_case_id)
        if not filepath.is_file():
            continue
        artifacts.append({
            "id": test_case_id,
            "file": str(filepath),
            "generated_at": datetime.fromtimestamp(filepath.stat().st_mtime, tz=timezone.utc).isoformat(),
        })
    return {"artifacts": artifacts}

@app.post("/run-test")
def run_test(payload: Dict[str, Any]):
    test_case = payload.get("test_case", {})
    base_url = normalize_base_url(payload.get("base_url", "http://localhost:8080"))

    if not test_case.get("id"):
        raise HTTPException(status_code=400, detail="test_case.id is required")

    try:
        filepath = code_gen.test_filepath(test_case["id"])
        if not filepath.is_file():
            raise HTTPException(
                status_code=409,
                detail="No saved Selenium script exists for this test case. Generate Selenium before running it.",
            )
        env = os.environ.copy()
        env["BASE_URL"] = base_url
        result = subprocess.run(
            [sys.executable, "-m", "pytest", "-q", filepath],
            cwd=str(Path(__file__).resolve().parents[2]),
            env=env,
            capture_output=True,
            text=True,
            timeout=TEST_EXECUTION_TIMEOUT,
        )
        return {
            "status": "passed" if result.returncode == 0 else "failed",
            "file": str(filepath),
            "exit_code": result.returncode,
            "output": (result.stdout + "\n" + result.stderr).strip(),
        }
    except subprocess.TimeoutExpired as e:
        return {
            "status": "timeout",
            "file": str(filepath) if "filepath" in locals() else None,
            "output": str(e),
        }
    except HTTPException:
        raise
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))

@app.post("/run-suite")
def run_suite(payload: Dict[str, Any]):
    suite = payload.get("suite", {})
    cases = suite.get("test_cases", [])
    base_url = normalize_base_url(payload.get("base_url", "http://localhost:8080"))
    if not cases:
        raise HTTPException(status_code=400, detail="suite.test_cases must not be empty")

    results = []
    for test_case in cases:
        try:
            filepath = code_gen.test_filepath(test_case.get("id", ""))
            if not filepath.is_file():
                results.append({
                    "id": test_case.get("id"),
                    "status": "error",
                    "output": "No saved Selenium script exists. Generate Selenium for this test case before running the suite.",
                })
                continue
            env = os.environ.copy()
            env["BASE_URL"] = base_url
            completed = subprocess.run(
                [sys.executable, "-m", "pytest", "-q", filepath],
                cwd=str(Path(__file__).resolve().parents[2]),
                env=env,
                capture_output=True,
                text=True,
                timeout=TEST_EXECUTION_TIMEOUT,
            )
            results.append({
                "id": test_case.get("id"),
                "status": "passed" if completed.returncode == 0 else "failed",
                "file": filepath,
                "output": (completed.stdout + "\n" + completed.stderr).strip(),
            })
        except subprocess.TimeoutExpired as e:
            results.append({"id": test_case.get("id"), "status": "timeout", "output": str(e)})
        except Exception as e:
            results.append({"id": test_case.get("id"), "status": "error", "output": str(e)})

    return {
        "status": "passed" if all(item["status"] == "passed" for item in results) else "failed",
        "count": len(results),
        "passed": sum(item["status"] == "passed" for item in results),
        "failed": sum(item["status"] != "passed" for item in results),
        "results": results,
    }
