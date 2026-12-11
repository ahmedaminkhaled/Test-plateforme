# DemoBlaze requirements

These five supplied user stories define the test scope. They are proposed business requirements, not claims that the live site already satisfies them. Test cases must distinguish expected behavior from observed behavior.

## US-01 — Create a customer account
Create an account with a unique username and password. The form requests both fields; unused credentials can register; duplicate username and empty fields are rejected; success and failure give understandable feedback. Focus: equivalence partitioning, negative testing, input validation.

## US-02 — Access an existing account
Log in and out securely. Valid credentials authenticate; incorrect credentials and empty fields do not; navigation reflects authenticated state; Logout ends the session. Focus: state transition, negative testing, equivalence partitioning.

## US-03 — Explore products by category
Filter the catalog by Phones, Laptops, and Monitors. Each category shows its relevant products; Home restores the full catalog; category switching should not reload the whole browser page. Focus: functional, navigation, state transitions.

## US-04 — Inspect a product before purchasing
Open a product details page that displays name, price, image, description, and Add to cart; returning to the catalog continues browsing. Focus: navigation, data consistency, UI validation.

## US-05 — Navigate through multiple catalog pages
Use Next and Previous to move through catalog pages. Next shows a subsequent product set when available; Previous returns to the prior set and cannot lead to an invalid page; category selection must persist. Focus: boundary value analysis, state transitions, navigation.
