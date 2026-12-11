# DemoBlaze verified UI reference

> Directly observed on the public site at `https://www.demoblaze.com/` on 2026-12-10. This is a locator/navigation reference, not a claim that requirements pass.

## Homepage and catalog

- The brand/home link is `#nava`; cart is `#cartur`; login is `#login2`; signup is `#signin2`.
- The catalog exposes visible categories Phones, Laptops, and Monitors. Each category link uses the repeated id `#itemc`, so locate it by visible text rather than treating the id as unique.
- On 2026-12-10, clicking Monitors replaced the existing `#tbodyid .card` nodes asynchronously. The resulting product links are selected by `#tbodyid .card a.hrefch` and displayed `Apple monitor 24` and `ASUS Full HD` (respectively `/prod.html?idp_=10` and `/prod.html?idp_=14`).
- Catalog paging uses `#prev2` and `#next2`. On the second observed full-catalog page, Previous remained visible and Next was absent.
- The homepage has visible carousel Previous and Next buttons. Observed slide labels included First slide, Second slide, and Third slide.
- Product links open `prod.html?idp_=<product-id>`. The observed MacBook air page (`idp_=11`) displayed its name, `$700  *includes tax`, a product description, and an `Add to cart` link.
- Product-price comparisons must be semantic: catalog cards may show a compact amount such as `$700`, while the details page adds decoration such as `*includes tax`. Compare the extracted numeric monetary amount, not the complete raw UI string.

## Public modals

- Signup opens modal `#signInModal` with Username and Password fields and a Sign up button.
- A duplicate DemoBlaze signup was observed to produce the native browser alert `This user already exist.`. A duplicate-registration test must wait for and assert that alert (for example, text containing `already exist`) and then accept it; it must not wait for the unobserved `#errors` label.
- Login opens modal `#logInModal` with username field `#loginusername`, password field `#loginpassword`, and a Log in button. Positive authentication needs a configured test account; it is not provided by the public site.
- Contact opens modal `#exampleModal` titled New message. It visibly includes Contact Email, Contact Name, Message, Close, and Send message. The captured identifiers include `#recipient-name` and `#message-text`; do not assume a selector for the email field without a runtime capture.

## Cart and checkout

- Cart opens at `/cart.html`, showing a Products table, a Total heading whose displayed value is `#totalp`, and a Place Order button.
- Place Order opens `#orderModal`. Its visible fields are Name (`#name`), Country (`#country`), City (`#city`), Credit card (`#card`), Month (`#month`), and Year (`#year`), plus Close and Purchase buttons.

## Automation rules

1. Wait for dynamic catalog contents after category/page actions; the product grid is asynchronous.
2. Use only the selectors and visible controls listed above. For unobserved validation/error/confirmation behavior, make it a test assertion instead of treating it as established fact.
3. Do not create persistent accounts, purchases, or contact messages during a read-only snapshot capture.
