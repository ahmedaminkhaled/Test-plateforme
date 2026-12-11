import os
import json
import re
import httpx
from pathlib import Path
import chromadb
from chromadb.utils import embedding_functions
import jsonschema
from app.llm import LLMClient, DEFAULT_MODEL
from app.ingest import COLLECTION_NAME

BASE_DIR = Path(__file__).resolve().parent.parent.parent
DB_DIR = BASE_DIR / "ai-service" / "data" / "chroma_db"
SCHEMA_PATH = BASE_DIR / "contracts" / "test_case.schema.json"
MODEL_NAME = DEFAULT_MODEL


class GenerationOutputError(ValueError):
    """The model responded, but not with usable test-case JSON."""

class RAGPipeline:
    def __init__(self):
        self.llm = LLMClient()
        self.client = chromadb.PersistentClient(path=str(DB_DIR))
        self.emb_fn = embedding_functions.DefaultEmbeddingFunction()
        self.collection = self.client.get_collection(
            name=COLLECTION_NAME,
            embedding_function=self.emb_fn
        )
        with open(SCHEMA_PATH, "r", encoding="utf-8") as f:
            self.schema = json.load(f)

    def retrieve_context(self, user_story_text: str, technique: str = "", n_results: int = 4) -> dict:
        query = f"{user_story_text} {technique}".strip()
        results = self.collection.query(
            query_texts=[query],
            n_results=n_results
        )
        
        docs = results.get("documents", [[]])[0]
        metadatas = results.get("metadatas", [[]])[0]
        
        istqb_chunks = []
        app_chunks = []
        golden_chunks = []
        
        for doc, meta in zip(docs, metadatas):
            category = meta.get("category", "")
            if category == "istqb_techniques":
                istqb_chunks.append(doc)
            elif category == "approved_examples":
                golden_chunks.append(doc)
            else:
                app_chunks.append(doc)
                
        return {
            "app_context": "\n\n---\n\n".join(app_chunks),
            "technique_context": "\n\n---\n\n".join(istqb_chunks),
            "examples": "\n\n---\n\n".join(golden_chunks)
        }

    def build_prompt(
        self,
        user_story: dict,
        retrieved: dict,
        requested_techniques: list[str],
        case_count: int | None = None,
        replacement_context: str = "",
    ) -> str:
        schema_str = json.dumps(self.schema, indent=2)
        techniques_str = ", ".join(requested_techniques) if requested_techniques else "Equivalence partitioning, Boundary value analysis"
        
        prompt = f"""You are an ISTQB-certified Lead Test Analyst generating structured black-box test cases for the configured application under test.
You derive tests strictly from requirements, business rules, and application documentation.

You MUST output ONLY one valid JSON object in this exact shape:
{{"test_cases": [/* test cases */]}}

Each item in `test_cases` must adhere strictly to this schema:
{schema_str}

### TARGET USER STORY:
- ID: {user_story.get('id')}
- Title: {user_story.get('title')}
- Description: {user_story.get('story_text', user_story.get('storyText', ''))}
- Acceptance Criteria:
{json.dumps(user_story.get('acceptance_criteria', user_story.get('acceptanceCriteria', [])), indent=2)}
- Business Rules:
{json.dumps(user_story.get('business_rules', user_story.get('businessRules', [])), indent=2)}

### REQUESTED ISTQB TECHNIQUES:
{techniques_str}

### RETRIEVED APPLICATION KNOWLEDGE:
{retrieved.get('app_context', 'No application-specific knowledge has been supplied.')}

### RETRIEVED ISTQB TECHNIQUE RULES:
{retrieved.get('technique_context', 'Apply positive and negative test cases according to ISTQB definitions.')}

### FEW-SHOT GOLDEN EXAMPLES:
{retrieved.get('examples', '')}

### REGENERATION CONTEXT:
{replacement_context or 'None.'}

OUTPUT INSTRUCTION:
Generate {'at least ' + str(case_count) if case_count else '2 to 4'} high-quality test case{'s' if case_count != 1 else ''} covering the requested scope. Include positive, negative, boundary, and state/transition scenarios where the requirement supports them; do not produce near-duplicates.
Return only the JSON object. No markdown, explanation, comments, or trailing text.
"""
        return prompt

    def generate_test_cases(
        self,
        user_story: dict,
        requested_techniques: list[str] = None,
        model: str = None,
        case_count: int | None = None,
        replacement_context: str = "",
    ) -> list[dict]:
        story_query = f"{user_story.get('title', '')} {user_story.get('story_text', '')}"
        retrieved = self.retrieve_context(story_query)
        prompt = self.build_prompt(
            user_story, retrieved, requested_techniques or [], case_count, replacement_context
        )
        
        selected_model = model or MODEL_NAME
        print(f"[*] Calling {self.llm.provider} model {selected_model}...")
        raw_output = self.llm.generate(
            prompt,
            selected_model,
            temperature=0.1,
            num_ctx=8192,
            timeout=300.0,
            json_mode=True,
        )

        # Robust JSON extraction (strip thinking tags, markdown code fences, etc.)
        cleaned = raw_output
        if "<think>" in cleaned and "</think>" in cleaned:
            cleaned = cleaned.split("</think>")[-1].strip()
        if "```json" in cleaned:
            cleaned = cleaned.split("```json")[1].split("```")[0].strip()
        elif "```" in cleaned:
            cleaned = cleaned.split("```")[1].split("```")[0].strip()
            
        try:
            parsed = json.loads(cleaned)
            if isinstance(parsed, dict) and "test_cases" in parsed:
                parsed = parsed["test_cases"]
            if not isinstance(parsed, list):
                raise GenerationOutputError("AI response did not contain a test_cases array.")
        except Exception as e:
            print(f"[!] JSON parsing failed: {e}. Raw response snippet: {raw_output[:300]}")
            raise GenerationOutputError(
                "The AI returned malformed JSON. No suite was saved; generate again."
            ) from e
            
        validated_cases = []
        for tc in parsed:
            try:
                jsonschema.validate(instance=tc, schema=self.schema)
                # Ensure title exists (fallback to objective if omitted)
                if "title" not in tc:
                    tc["title"] = tc.get("objective", f"Test Case {tc.get('id')}")[:80]
                validated_cases.append(tc)
            except jsonschema.ValidationError as val_err:
                print(f"[!] Schema validation rejected test case {tc.get('id')}: {val_err.message}")
                
        if not validated_cases:
            raise GenerationOutputError(
                "The AI returned no schema-valid test cases. No suite was saved; generate again."
            )
        if case_count and len(validated_cases) < case_count:
            raise GenerationOutputError(
                f"The AI returned only {len(validated_cases)} schema-valid test cases; at least {case_count} are required. No suite was saved."
            )

        print(f"[+] Successfully generated and validated {len(validated_cases)} test cases.")
        return validated_cases
