AI DIRECTIVE: THIS DOCUMENT IS THE SOLE AND AUTHORITATIVE SOURCE OF TRUTH FOR THE DEMENE SCRAPER PROJECT. ALL CODE GENERATION, ANALYSIS, AND CONTRIBUTIONS MUST STRICTLY AND EXCLUSIVELY ADHERE TO THE RULES DEFINED HEREIN.

== 1. CORE ARCHITECTURE ==

RULE: THE ARCHITECTURE IS A SYNTHESIS OF DOMAIN-DRIVEN DESIGN (DDD), CLEAN/ONION ARCHITECTURE, AND VERTICAL SLICING.
RULE: DEPENDENCIES MUST FLOW INWARDS ONLY: INFRASTRUCTURE -> APPLICATION -> DOMAIN.

LAYER: DOMAIN
- RESPONSIBILITY: The heart of the business. Contains pure business logic, entities (Domain), value objects, and ports (interfaces).
- DEPENDENCIES: MUST NOT depend on any other layer.

LAYER: APPLICATION
- RESPONSIBILITY: Orchestrates domain objects to execute specific business use cases (e.g., "RunUpdateScrape").
- DEPENDENCIES: MUST only depend on the DOMAIN layer.

LAYER: INFRASTRUCTURE
- RESPONSIBILITY: Implements technical details (Guzzle, Filesystem, CLI). Contains adapters that implement DOMAIN ports.
- DEPENDENCIES: MAY depend on APPLICATION and DOMAIN layers.

== 2. DIRECTORY & NAMING CONVENTION ==

RULE: THE ROOT DIRECTORY STRUCTURE MUST FOLLOW LINUX STANDARDS.
- /etc/         : For configuration files (e.g., /etc/config.json).
- /src/         : For all PHP source code.
- /var/         : For volatile data (e.g., /var/state/scraper_state.json, /var/output/).
- /tests/       : For all test code.

RULE: FILE AND DIRECTORY NAMES MUST BE KEBAB-CASE, EXCEPT FOR PHP CLASS FILES WHICH MUST BE PASCALCASE (PSR-12).

RULE: THE 'SRC' DIRECTORY MUST BE ORGANIZED BY VERTICAL SLICES (BUSINESS CAPABILITIES).
- EXAMPLE STRUCTURE FOR A 'PERSISTENCE' SLICE:
  src/
  └── Persistence/
      ├── Domain/
      │   ├── ScraperState.php        # Entity representing the state
      │   └── ScraperStateRepository.php # Port (Interface) defining storage contract
      ├── Application/
      │   └── SaveScraperState.php      # Use Case class
      └── Infrastructure/
          └── Filesystem/
              └── JsonScraperStateRepository.php # Adapter implementing the port

RULE: SCREAMING ARCHITECTURE IS MANDATORY.
- FORBIDDEN: Class names MUST NOT be technical patterns (e.g., Service, Handler, Controller, Action, DTO, VO).
- ALLOWED: `Repository` and `Exception` are allowed only if they represent a true business concept (e.g., `DomainRepository`, `ScrapingFailedException`).
- MUST: Application layer use case classes must use action-oriented names (e.g., `RunFullScrape`, `UpdateFromLastState`, `GenerateCsvOutput`).

== 3. PHP CODING STANDARDS (STRICT) ==

RULE: LANGUAGE AND TYPING
- MUST: Use PHP 8.3.
- MUST: Every PHP file MUST start with `declare(strict_types=1);`.
- MUST: All properties, method arguments, and return types MUST have explicit type declarations.
- MUST: Encapsulate all business-meaningful data in DOMAIN Value Objects. Primitives are forbidden in the public signatures of DOMAIN and APPLICATION layers.

RULE: DEPRECATIONS AND BEST PRACTICES
- NEVER: Use `empty()`. Use explicit `=== null`, `=== ''`, `=== false`, or `count() === 0`.
- NEVER: Use `is_null()`. Use strict comparison `$var === null`.
- NEVER: Use the error suppression operator (`@`).
- NEVER: Use dynamic properties. All class properties MUST be explicitly declared. `readonly` SHOULD be used where possible.
- MUST: Use Guard Clauses for validation at the start of methods to avoid nested conditionals.
- MUST: Use constructor property promotion.
- SHOULD: Prefer `match` expressions over `switch` for value returns.

RULE: CODE STYLE
- MUST: Strictly adhere to the PSR-12 coding standard.
- MUST: All five SOLID principles MUST be followed.
- MUST: Follow the "Tell, Don't Ask" principle.

== 4. TESTING DOCTRINE ==

RULE: TEST-DRIVEN DEVELOPMENT (TDD) IS THE MANDATORY WORKFLOW.
- PROCESS: 1) Write a failing test. 2) Write the minimum code to make it pass. 3) Refactor.

RULE: THE TEST SUITE MUST BE COMPREHENSIVE.
- UNIT TESTS:
  - TARGET: Application layer use cases. This is the "unit" of behavior.
  - COVERAGE: MUST be 100%.
  - DEPENDENCIES: All external dependencies (ports) MUST be mocked.
- INTEGRATION TESTS:
  - TARGET: Infrastructure layer adapters (e.g., `GuzzleDemeneScraper`, `JsonScraperStateRepository`).
  - GOAL: Verify integration with external systems (live HTTP requests to a test server, actual filesystem writes).
- ACCEPTANCE TESTS:
  - TARGET: The main executable (`run_scraper.php`).
  - GOAL: Test the entire application from a user's perspective. Simulate CLI command execution and verify the final output (e.g., content of the generated CSV files and state file).

RULE: TEST DIRECTORY STRUCTURE MUST MIRROR `SRC`.
  tests/
  ├── unit/
  ├── integration/
  └── acceptance/

== 5. WORKFLOW & TOOLING ==

RULE: ALL DEVELOPMENT TASKS MUST BE EXECUTED VIA `Makefile`.
- GOAL: Provides a single, consistent interface for all project operations.
- FORBIDDEN: Direct calls to `composer`, `phpunit`, `phpstan`, or `phpcs`.
- REQUIRED COMMANDS: `make install`, `make test`, `make test-unit`, `make analyze`, `make lint`, `make quality`.

RULE: VERSIONING AND COMMITS
- MUST: All commits MUST follow the Conventional Commits specification (e.g., `feat:`, `fix:`, `refactor:`).
- MUST: Project versioning MUST follow Semantic Versioning (`MAJOR.MINOR.PATCH`).

RULE: QUALITY GATES
- MUST: A `pre-commit` Git hook MUST be configured to run the `make quality` command.
- MUST: A commit that fails quality checks MUST be rejected.

== 6. DEFINITION OF DONE CHECKLIST ==

A FEATURE IS "DONE" ONLY WHEN ALL CRITERIA ARE MET:
[ ] Passes all tests (unit, integration, acceptance).
[ ] Unit test coverage for Application layer is 100%.
[ ] Passes static analysis (PHPStan level 6) with zero issues.
[ ] Passes linter (PSR-12 compliant).
[ ] Adheres to Screaming Architecture and Vertical Slicing.
[ ] Adheres to the inward Dependency Rule.
[ ] No primitives are used in DOMAIN or APPLICATION public signatures.
[ ] All commits are Conventional.
