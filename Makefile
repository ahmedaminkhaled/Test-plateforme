SHELL := /usr/bin/env bash
.DEFAULT_GOAL := help

COMPOSE ?= docker compose

.PHONY: help up down logs ps ingest test-suite1 test-suite2 test-suite3 test-suite4

help: ## Show available commands.
	@awk 'BEGIN {FS = ":.*##"}; /^[a-zA-Z0-9_-]+:.*##/ {printf "%-16s %s\n", $$1, $$2}' $(MAKEFILE_LIST)

up: ## Build and start all Testgen services via Docker Compose.
	$(COMPOSE) up --build --detach

down: ## Stop project services.
	$(COMPOSE) down

logs: ## Follow project service logs.
	$(COMPOSE) logs --follow

ps: ## Show status of Docker Compose services.
	$(COMPOSE) ps

ingest: ## Run the AI knowledge-base ingest command inside ai-service.
	$(COMPOSE) run --rm --no-deps ai-service python -m app.ingest

test-suite1: ## Run functional automation tests in Chrome.
	HEADLESS=1 BROWSER=chrome ai-service/venv/bin/pytest -m functional

test-suite2: ## Run cross-browser tests in Chrome; configure GeckoDriver for the Firefox pass.
	HEADLESS=1 BROWSER=chrome ai-service/venv/bin/pytest -m cross_browser

test-suite3: ## Run responsive-design automation tests in Chrome.
	HEADLESS=1 BROWSER=chrome ai-service/venv/bin/pytest -m responsive

test-suite4: ## Run bounded performance and robustness tests in Chrome.
	HEADLESS=1 BROWSER=chrome ai-service/venv/bin/pytest -m performance_robustness
