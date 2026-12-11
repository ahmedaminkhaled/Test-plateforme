# DemoBlaze generation rules

1. Generate tests only for US-01 through US-10 in `data/requirements/demoblaze_user_stories.md`.
2. Refer to the verified UI reference for locators/navigation, never for unverified validation or confirmation claims.
3. Keep user-provided credentials, card details, and contact messages in test configuration; do not hard-code real personal information.
4. Tests that create accounts, submit messages, add cart items, or purchase must use isolated data and state their cleanup/side-effect precondition.
5. When an exact expected value is unobserved, use a runnable observable-behaviour assertion instead of inventing a value or saving an incomplete test.
# Repeatable account-registration data

DemoBlaze keeps accounts created by earlier test runs. A positive registration test must create its username at runtime, such as `f"testgen_{uuid4().hex[:12]}"`; it must never reuse a fixed string such as `testuser_12345`. A stable valid password may be reused.

# Positive login configuration

There is no public “valid user.” A positive login or logout test must read `DEMOBLAZE_TEST_USERNAME` and `DEMOBLAZE_TEST_PASSWORD` from the runtime environment, fail with a setup message if they are absent, and use `#loginusername` and `#loginpassword`. Never write fake credentials such as `valid_user` or `valid_pass` into a generated test.

# DemoBlaze registration outcomes

DemoBlaze may report signup outcomes through a native JavaScript alert rather than a page label. The observed duplicate-account outcome is `This user already exist.`. A duplicate-registration test must use the configured existing account, wait for `EC.alert_is_present()`, assert that the alert text contains `already exist`, and accept the alert. Do not assume `#errors` becomes visible.

# Semantic UI-value comparisons

Never compare raw display text when the application can decorate the same value differently across views. DemoBlaze details prices append text such as `*includes tax`; catalog cards can show only the amount. For a price/amount consistency test, extract and compare the numeric monetary value. Normalize surrounding whitespace for names and other text before comparison. Formatting decoration alone is not a product defect.

