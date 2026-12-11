# Runtime DOM snapshot: Monitors category

> Captured from the public DemoBlaze homepage after clicking **Monitors** on 2026-12-10. This is selector and current catalog-content evidence only.

- Starting page: `https://www.demoblaze.com/`
- Category action: `//a[@id='itemc' and normalize-space()='Monitors']`
- Dynamic container: `#tbodyid`
- Product-card selector: `#tbodyid .card`
- Product-link/title selector: `#tbodyid .card a.hrefch`

## Observed rendered results

| Title | Product URL |
| --- | --- |
| Apple monitor 24 | `/prod.html?idp_=10` |
| ASUS Full HD | `/prod.html?idp_=14` |

## Synchronization evidence

Clicking the category replaces the previous `.card` DOM nodes. Selenium tests should capture an existing card before the click and wait with `EC.staleness_of(previous_card)` before reading new `#tbodyid .card` elements. Do not use a fixed sleep.
