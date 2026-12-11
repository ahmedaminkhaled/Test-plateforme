# Test-design guidance for DemoBlaze

Use only the supplied requirements as the source of expected behavior. A live observation proves that a control exists; it does not prove the control validates input or completes an action correctly.

- **Equivalence partitioning:** use valid/invalid/empty username, password, email, and contact-field classes for US-01, US-02, and US-09.
- **State transition:** cover unauthenticated/authenticated/logged-out states (US-02), category/page selection (US-03/US-05), and carousel boundaries (US-10).
- **Boundary value analysis:** use first/last catalog page, empty/single/multiple cart states, and required checkout fields. Do not invent character limits or card formats not supplied by requirements.
- **Decision table:** for US-08, combine cart non-empty/empty, mandatory field completion, and payment validity. Expected outcomes must come from the story, not unverified current behavior.

Every negative case must assert both feedback and that the prohibited state change did not occur.
