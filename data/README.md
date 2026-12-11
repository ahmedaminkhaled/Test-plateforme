# Data boundaries

Store requirements, acceptance criteria, and business rules in `requirements/`.
Only place approved black-box guidance in `knowledge_base/`:

- `app_docs/` — user-facing application documentation
- `istqb_techniques/` — testing-technique reference material
- `approved_examples/` — reviewed test-case examples
- `runtime_dom/` — sanitized DOM snapshots from the selected test target,
  used only for Selenium selectors and navigation references

Never add secrets, production data, or personally identifiable information.
Runtime DOM captures must strip scripts, styles, hidden/password inputs and
field values before ingestion. Generated and validated test cases belong in their respective
`test_cases/` folders and must comply with `contracts/test_case.schema.json`.
