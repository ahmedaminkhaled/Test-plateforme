import ast
import re
from pathlib import Path

from app.llm import LLMClient, DEFAULT_MODEL

BASE_DIR = Path(__file__).resolve().parent.parent.parent
TESTS_DIR = BASE_DIR / "automation" / "tests"
MODEL_NAME = DEFAULT_MODEL  # e.g. "nvidia/nemotron-3-ultra-550b-a55b:free"

MAX_REFERENCE_CHARS = 200_000
MAX_ATTEMPTS = 2
SUPPORTED_FIXTURES = {"driver", "base_url"}
ALLOWED_ENV = {"DEMOBLAZE_TEST_USERNAME", "DEMOBLAZE_TEST_PASSWORD", "SELENIUM_WAIT_TIMEOUT"}


class CodeGenerator:
    def __init__(self):
        TESTS_DIR.mkdir(parents=True, exist_ok=True)
        self.llm = LLMClient()
        reference_dir = BASE_DIR / "data" / "knowledge_base"
        references = [path.read_text(encoding="utf-8")
                      for path in sorted(reference_dir.rglob("*.md"))]
        self.source_reference = "\n\n---\n\n".join(references)
        if len(self.source_reference) > MAX_REFERENCE_CHARS:
            print(f"[!] Application reference truncated to {MAX_REFERENCE_CHARS} characters.")
            self.source_reference = self.source_reference[:MAX_REFERENCE_CHARS]

    def test_filepath(self, test_case_id: str) -> Path:
        """Return the saved Selenium script path for a canonical test-case id."""
        normalized_id = (test_case_id or "TC_000").replace("-", "_").lower()
        return TESTS_DIR / f"test_{normalized_id}.py"

    def _suite_mark(self, test_case: dict) -> str:
        objective = re.sub(r"[-\s]+", "_", str(test_case.get("objective") or "").lower())
        if "responsive" in objective:
            return "responsive"
        if "cross_browser" in objective:
            return "cross_browser"
        if "performance" in objective or "robustness" in objective:
            return "performance_robustness"
        return "functional"

    def _build_prompt(self, test_case: dict) -> str:
        return f"""You are a Senior Test Automation Engineer. Write one pytest + Selenium WebDriver test for the test case below.

<application_reference>
{self.source_reference}
</application_reference>

<test_case>
ID: {test_case.get('id')}
Title: {test_case.get('title', test_case.get('id'))}
Objective: {test_case.get('objective')}
Preconditions: {test_case.get('preconditions')}
Test data: {test_case.get('test_data')}
Steps: {test_case.get('steps')}
Expected result: {test_case.get('expected_result')}
Type: {test_case.get('type')}
Design technique: {test_case.get('design_technique')}
</test_case>

STRUCTURE
- Mark the test function with @pytest.mark.{self._suite_mark(test_case)}.
- The test accepts only the fixtures `driver` and `base_url`. Do not define or request any other fixture.
- Read only these environment variables: DEMOBLAZE_TEST_USERNAME, DEMOBLAZE_TEST_PASSWORD, SELENIUM_WAIT_TIMEOUT.
- Take selectors from the application reference. Do not invent IDs, endpoints, messages or product names.
- No placeholders and no TODO comments.

ASSERTIONS
- Assert the behaviour stated in the Expected result, neither weaker nor stronger. If the application is wrong, the test must fail.
- Every verification is an assert, or pytest.fail on an unexpected event. Never write `pass` in place of a check.
- Do not assume that content must change or that more than one page exists unless the test case requires it.
- When exact data is unverified, assert observable behaviour: results are non-empty, cards show a title, price and link, or navigation state is preserved.
- If a precondition must be reached (for example, the last page), assert that it was reached.
- Do not use pytest.fail for missing setup or configuration.

WAITS, CONTROLS AND LOOPS
- Use WebDriverWait(driver, int(os.getenv("SELENIUM_WAIT_TIMEOUT", "60"))). A shorter wait is allowed only to confirm that something does not happen. No sleep calls.
- A control is unavailable if it is absent, hidden or disabled. Check all three; is_enabled() alone is True for hidden elements. Never click a hidden control.
- Every loop has a maximum iteration count. Never write `while True`.
- After an action that reloads the grid, wait for the old element to go stale before reading new content.

APPLICATION RULES
- Successful registration: generate a new username with uuid.uuid4().hex.
- Successful login or logout: read DEMOBLAZE_TEST_USERNAME and DEMOBLAZE_TEST_PASSWORD, assert both are set, and use #loginpassword for the password.
- Duplicate registration: use those same existing credentials and check the native alert with EC.alert_is_present(), not an inline error label.
- Category tests: keep a reference to an existing #tbodyid .card, click the category link, wait with EC.staleness_of, then read titles from #tbodyid .card a.hrefch.

COMPARING VALUES
- Compare meaning, not formatting. Strip whitespace from names.
- For prices, remove thousands separators, then extract the number: re.search(r"\\d+(?:\\.\\d+)?", text.replace(",", "")).

Output only one ```python code block, with no text before or after it.
"""

    def _extract_code(self, raw: str) -> str:
        cleaned = raw.split("</think>")[-1].strip()
        blocks = re.findall(r"```(?:python)?[ \t]*\n(.*?)```", cleaned, re.DOTALL)
        if blocks:
            return max(blocks, key=len).strip()
        if "```" in cleaned:
            raise ValueError("Unclosed code block: the response was probably cut off.")
        return cleaned

    def _validate(self, code: str, test_case: dict) -> None:
        """Raise ValueError if the generated code breaks a rule."""
        if re.search(r"<｜(?:begin|end)▁of▁sentence｜>|replace <|\bTODO\b", code, re.IGNORECASE):
            raise ValueError("Code contains a placeholder or model control token.")
        if re.search(r"[\u2500-\u27ff\ue000-\uf8ff]", code):
            raise ValueError("Code contains invalid model control characters.")

        env_names = re.findall(
            r"os\.(?:getenv\(|environ\.get\(|environ\[)\s*[\"']([^\"']+)[\"']", code)
        unknown = sorted(set(env_names) - ALLOWED_ENV)
        if unknown:
            raise ValueError("Unsupported environment variable(s): " + ", ".join(unknown))

        if re.search(r"pytest\.fail\s*\(\s*f?['\"][^'\"]*"
                     r"(?:missing|setup|configur|environment variable|snapshot|selector)",
                     code, re.IGNORECASE):
            raise ValueError("Do not use pytest.fail() for missing setup.")

        try:
            tree = ast.parse(code)
        except SyntaxError as error:
            raise ValueError(f"Code is incomplete or invalid: {error}") from error

        tests = [n for n in ast.walk(tree)
                 if isinstance(n, ast.FunctionDef) and n.name.startswith("test_")]
        if not tests:
            raise ValueError("No test_ function found.")
        for test in tests:
            unsupported = sorted({a.arg for a in test.args.args} - SUPPORTED_FIXTURES)
            if unsupported:
                raise ValueError("Unsupported pytest fixture(s): " + ", ".join(unsupported))

        nodes = list(ast.walk(tree))
        if not any(isinstance(n, ast.Assert) for n in nodes):
            raise ValueError("The test has no assert statement.")
        for node in nodes:
            if isinstance(node, ast.If) and all(isinstance(s, ast.Pass) for s in node.body):
                raise ValueError("An `if` block contains only `pass`; assert instead.")
            if isinstance(node, ast.While) and isinstance(node.test, ast.Constant) and node.test.value:
                raise ValueError("Unbounded `while True` loop.")
            if isinstance(node, ast.Call):
                name = getattr(node.func, "attr", getattr(node.func, "id", ""))
                if name == "sleep":
                    raise ValueError("Use WebDriverWait instead of sleep.")

        intent = " ".join(str(test_case.get(k, ""))
                          for k in ("title", "objective", "expected_result")).lower()
        if "login" in intent and ("successful" in intent or "valid credential" in intent):
            required = ("DEMOBLAZE_TEST_USERNAME", "DEMOBLAZE_TEST_PASSWORD", "loginpassword")
            if any(item not in code for item in required):
                raise ValueError("A positive login test must use the runtime credentials "
                                 "and the #loginpassword selector.")

    def generate_selenium_test(self, test_case: dict, model: str = None) -> str:
        """Generate, validate and save a Pytest + Selenium script for one test case."""
        selected_model = model or MODEL_NAME
        base_prompt = self._build_prompt(test_case)
        prompt = base_prompt

        for attempt in range(1, MAX_ATTEMPTS + 1):
            print(f"[*] Generating {test_case.get('id')} with {self.llm.provider} "
                  f"model {selected_model} (attempt {attempt})...")
            # num_ctx is an Ollama option; OpenRouter models do not need it.
            raw = self.llm.generate(prompt, selected_model, temperature=0.2,
                                    num_ctx=32768, timeout=600.0)
            try:
                code = self._extract_code(raw)
                self._validate(code, test_case)
                break
            except ValueError as error:
                if attempt == MAX_ATTEMPTS:
                    raise
                prompt = (f"{base_prompt}\nYour previous answer was rejected: {error}\n"
                          "Return the complete corrected file.")

        filepath = self.test_filepath(test_case.get("id", "TC_000"))
        filepath.write_text(code, encoding="utf-8")
        print(f"[+] Saved Selenium test script to {filepath}")
        return str(filepath)