"""Provider-neutral text generation for Ollama and OpenRouter."""

import os
from threading import Lock
from pathlib import Path

import httpx
from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parent.parent.parent
load_dotenv(BASE_DIR / "ai-service" / ".env")

AI_PROVIDER = os.getenv("AI_PROVIDER", "ollama").strip().lower()
DEFAULT_MODEL = os.getenv("LLM_MODEL", "qwen2.5:7b")
OLLAMA_URL = os.getenv("OLLAMA_BASE_URL", "http://127.0.0.1:11434").rstrip("/")
OPENROUTER_URL = os.getenv("OPENROUTER_BASE_URL", "https://openrouter.ai/api/v1").rstrip("/")
_generation_lock = Lock()


class LLMGenerationBusyError(RuntimeError):
    """Raised when another AI generation is already running in this service."""


class LLMProviderUnavailableError(RuntimeError):
    """Raised when the configured LLM provider cannot be reached."""


class LLMClient:
    def __init__(self):
        if AI_PROVIDER not in {"ollama", "openrouter"}:
            raise ValueError("AI_PROVIDER must be either 'ollama' or 'openrouter'.")
        self.provider = AI_PROVIDER

    def _openrouter_headers(self) -> dict[str, str]:
        key = os.getenv("OPENROUTER_API_KEY", "").strip()
        if not key:
            raise ValueError("OPENROUTER_API_KEY is not configured in ai-service/.env.")
        return {
            "Authorization": f"Bearer {key}",
            "Content-Type": "application/json",
            "HTTP-Referer": os.getenv("OPENROUTER_APP_URL", "http://localhost:4200"),
            "X-OpenRouter-Title": os.getenv("OPENROUTER_APP_NAME", "Testgen"),
        }

    def generate(
        self,
        prompt: str,
        model: str | None,
        *,
        temperature: float,
        num_ctx: int,
        timeout: float,
        json_mode: bool = False,
    ) -> str:
        if not _generation_lock.acquire(blocking=False):
            raise LLMGenerationBusyError(
                "Another AI generation is already running. Wait for it to finish before starting another one."
            )
        selected_model = model or DEFAULT_MODEL
        try:
            if self.provider == "ollama":
                with httpx.Client(timeout=timeout) as client:
                    request_body = {
                        "model": selected_model, "prompt": prompt, "stream": False,
                        "options": {"temperature": temperature, "num_ctx": num_ctx},
                    }
                    if json_mode:
                        request_body["format"] = "json"
                    response = client.post(f"{OLLAMA_URL}/api/generate", json=request_body)
                    response.raise_for_status()
                    return response.json().get("response", "").strip()

            with httpx.Client(timeout=timeout) as client:
                request_body = {
                    "model": selected_model,
                    "messages": [{"role": "user", "content": prompt}],
                    "temperature": temperature,
                }
                if json_mode:
                    request_body["response_format"] = {"type": "json_object"}
                response = client.post(f"{OPENROUTER_URL}/chat/completions", headers=self._openrouter_headers(), json=request_body)
                response.raise_for_status()
                choices = response.json().get("choices", [])
                if not choices:
                    raise ValueError("OpenRouter returned no completion choices.")
                content = choices[0].get("message", {}).get("content", "")
                if not content:
                    raise ValueError("OpenRouter returned an empty completion.")
                return content.strip()
        except httpx.RequestError as error:
            raise LLMProviderUnavailableError(
                f"Cannot reach the configured {self.provider} provider: {error}. Check your internet connection, VPN/firewall, and provider status."
            ) from error
        finally:
            _generation_lock.release()

    def list_models(self) -> list[str]:
        if self.provider == "ollama":
            with httpx.Client(timeout=10.0) as client:
                response = client.get(f"{OLLAMA_URL}/api/tags")
                response.raise_for_status()
            return [item.get("name") for item in response.json().get("models", []) if item.get("name")]

        configured = [item.strip() for item in os.getenv("OPENROUTER_MODELS", "").split(",") if item.strip()]
        if configured:
            return configured
        with httpx.Client(timeout=15.0) as client:
            response = client.get(f"{OPENROUTER_URL}/models", headers=self._openrouter_headers())
            response.raise_for_status()
        return sorted(item.get("id") for item in response.json().get("data", []) if item.get("id"))

    def health(self) -> dict:
        try:
            models = self.list_models()
            return {"status": "ok", "provider": self.provider, "models": len(models)}
        except Exception as error:
            return {"status": "offline", "provider": self.provider, "message": str(error)}
