
# AGENTS.md

# VELORA Backend - AI Agent Instructions

## 1. Project Overview

VELORA is an e-commerce platform for clothing and shoes.

### Backend Technology Stack

- PHP 8.5
- Laravel 13
- MySQL
- RESTful API
- Laravel Sanctum for authentication
- Pest for testing
- Redis and Laravel Queue may be introduced when needed.

The backend application is located in:

`backend-app/`

The project uses a monorepo structure:

```text
VELORA/
├── backend-app/
├── frontend-app/
├── docs/
└── AGENTS.md
```

The backend is developed as a Modular Monolith.

### Prerequisites

Before starting backend work, verify the toolchain:

```sh
php -v
composer -V
```

- The target runtime is PHP 8.5. The current `backend-app/composer.json` still declares `php: ^8.3`; report this gap instead of silently upgrading PHP or changing constraints.
- **Never install or upgrade PHP automatically.** If PHP or Composer is missing or incompatible, tell the user and ask how to proceed.
- **Never install Laravel Boost automatically** (`composer require laravel/boost --dev` or `php artisan boost:install`). Do not add packages without explaining why and obtaining approval.

---

## 2. Core Architecture Principles

The project follows three main architectural principles:

1. Modular Monolith
2. Domain-Driven Design (DDD)
3. Clean Architecture

Understand the purpose of each principle before making architectural decisions.

### 2.1 Modular Monolith

- Keep the application as one deployable Laravel application.
- Organize business functionality into independent modules.
- Each module must have a clearly defined responsibility.
- Avoid unnecessary dependencies between modules.
- Do not create microservices unless explicitly requested and approved.

### 2.2 Domain-Driven Design (DDD)

- Design the system around business domains and business rules.
- Identify entities, value objects, aggregates, domain services, and domain events when appropriate.
- Keep business logic inside the appropriate domain.
- Avoid placing business rules directly inside controllers.
- Respect bounded context boundaries.
- Do not share domain models across bounded contexts without a clear reason.

### 2.3 Clean Architecture

Separate responsibilities into appropriate layers:

- Domain: Core business rules and domain models.
- Application: Use cases and application workflows.
- Infrastructure: Database, Eloquent, external services, and technical implementations.
- Presentation: Controllers, requests, resources, and API endpoints.

Dependency rules:

- Dependencies must point inward.
- Domain must not depend on Laravel, Eloquent, or infrastructure.
- Application must not depend directly on presentation or infrastructure implementations.
- Infrastructure implements interfaces defined by inner layers when appropriate.
- Controllers should remain thin and delegate work to application services or use cases.

Do not introduce unnecessary abstractions. Apply architecture principles according to actual requirements.

---

## 3. Module Development Rules

- Every module must have a clear business responsibility.
- Keep module-specific business logic inside its module.
- Do not access another module's internal implementation directly.
- Communicate between modules through clearly defined interfaces, application services, or domain events when appropriate.
- Avoid circular dependencies between modules.
- Do not duplicate business rules across modules.
- Keep module boundaries clear and consistent.

Example module structure:

```text
modules/
└── Catalog/
    ├── Domain/
    │   ├── Entities/
    │   ├── ValueObjects/
    │   ├── Repositories/
    │   └── Events/
    ├── Application/
    │   ├── UseCases/
    │   └── DTOs/
    ├── Infrastructure/
    │   └── Persistence/
    └── Presentation/
        ├── Controllers/
        ├── Requests/
        └── Resources/
```

This is an example, not a mandatory structure for every module.

Create folders and classes only when they provide real value.

---

## 4. Laravel Development Standards

### 4.1 Controllers

- Keep controllers thin.
- Do not place complex business logic inside controllers.
- Validate incoming requests using Form Request classes when appropriate.
- Delegate business workflows to the Application layer.
- Return consistent API responses through Resources or the project's established response format.

### 4.2 Models and Database

- Use Eloquent models in the Infrastructure layer.
- Do not expose Eloquent models directly to the Domain layer.
- Use migrations for database schema changes.
- Use meaningful table, column, and relationship names.
- Add indexes and foreign keys where appropriate.
- Use database transactions for operations that require data consistency.
- Consider concurrency issues for inventory and order processing.
- Never modify production data or execute destructive database operations without explicit approval.

### 4.3 Business Logic

- Keep business rules in the Domain layer whenever possible.
- Use Application Use Cases to coordinate business workflows.
- Avoid fat controllers and fat Eloquent models.
- Avoid unnecessary service classes that only forward calls without adding meaningful responsibility.
- Do not duplicate business logic.

### 4.4 API Development

- Follow RESTful API conventions.
- Use consistent HTTP status codes.
- Use Form Requests for validation where appropriate.
- Use API Resources for response transformation.
- Apply authentication and authorization on the backend.
- Never rely only on frontend route guards for security.
- Keep API response formats consistent.

### 4.5 Authentication and Authorization

- Use Laravel Sanctum for API authentication.
- Protect private endpoints with appropriate authentication middleware.
- Enforce authorization using Policies, Gates, or other appropriate backend mechanisms.
- Never expose passwords, tokens, or sensitive information in API responses or logs.

### 4.6 Error Handling

- Handle expected business errors clearly.
- Do not expose internal exceptions, stack traces, or sensitive system details to API clients.
- Use consistent error response structures.
- Avoid silently ignoring exceptions.

---

## 5. Coding Quality

- Write clean, readable, and maintainable code.
- Follow PSR-12 coding standards.
- Use meaningful class, method, and variable names.
- Keep methods focused on one responsibility.
- Avoid unnecessary complexity and overengineering.
- Use dependency injection where appropriate.
- Prefer explicit and understandable code over clever code.
- Avoid duplicated code.
- Add comments only when they explain important decisions or non-obvious behavior.
- Do not add dependencies without a clear reason.
- Do not change existing coding conventions without a good reason.

---

## 6. Testing Standards

Use Pest as the primary testing framework.

- Write tests for important business rules.
- Test Application Use Cases.
- Test API endpoints and validation behavior.
- Test authorization and authentication.
- Test important edge cases.
- Test inventory and order workflows carefully.
- Include tests for database consistency and concurrency-sensitive operations where appropriate.
- Do not claim tests passed unless they were actually executed successfully.

When implementing a feature:

1. Identify the expected behavior.
2. Add or update relevant tests.
3. Run the appropriate test suite.
4. Report test results honestly.

---

## 7. Documentation Rules

The `docs/` directory contains the project's architecture and technical documentation.

The documents under `docs/` are the **current proposed baseline**, not formally approved decisions. Most are still marked "Design proposal — awaiting review". Follow them as working constraints, but obtain explicit user approval before implementing any significant architectural decision that is still under review.

Before implementing any feature:

1. Read the relevant documentation.
2. Understand the current architecture and business rules.
3. Identify affected modules and their boundaries.
4. Check whether the proposed implementation conflicts with existing decisions.
5. Ask for clarification when important requirements are missing.

### Documentation Synchronization

Documentation must stay consistent with the actual implementation.

After implementing a feature:

- Update affected business rules when necessary.
- Update domain and bounded context documentation when necessary.
- Update module responsibilities and boundaries when necessary.
- Update database design and ERD when the schema changes.
- Update API documentation when endpoints or response formats change.
- Update testing documentation when the testing strategy changes.
- Update relevant Architecture Decision Records (ADRs) when important architectural decisions change.

Do not update unrelated documentation.

Never silently change an approved architectural decision.

If a proposed implementation requires an architectural change:

1. Explain the reason.
2. Describe the impact.
3. Present alternatives when appropriate.
4. Wait for approval before making significant architectural changes.

---

## 8. Git Commit Message Guidelines

When implementation work is completed, review the actual changes and suggest a suitable Git commit message.

Follow the Conventional Commits format:

`<type>(<scope>): <description>`

### Common Types

- `feat`: Add a new feature.
- `fix`: Fix a bug.
- `refactor`: Refactor code without changing behavior.
- `docs`: Update documentation.
- `test`: Add or update tests.
- `chore`: Maintenance tasks or configuration changes.
- `perf`: Improve performance.
- `style`: Formatting changes without affecting logic.
- `build`: Changes to build system or dependencies.
- `ci`: Changes to CI/CD configuration.

### Commit Message Rules

- Use clear and concise descriptions.
- Use lowercase for the description.
- Use imperative mood, such as "add", "fix", or "update".
- Keep the message focused on one logical change.
- Include scope when it helps identify the affected module.
- Do not suggest a commit message before reviewing the actual changes.
- Do not include unrelated changes in one commit message.
- Do not execute `git commit` unless explicitly requested.
- Do not push changes unless explicitly requested.

### Examples

```text
feat(catalog): add product listing endpoint

feat(auth): implement customer registration

fix(cart): prevent adding products with insufficient stock

refactor(order): extract order creation logic

test(inventory): add stock reservation tests

docs(architecture): update bounded context documentation

chore(deps): update backend dependencies
```

### After Completing a Task

Include the following in your final report:

1. Summary of changes.
2. Files created, modified, or deleted.
3. Tests executed and their results.
4. Any documentation updates.
5. Suggested Git commit message.

If multiple independent changes exist, suggest separate commit messages when appropriate.

A suggested commit message does not mean the changes have been committed.

---

## 9. Development Workflow

Follow this workflow when implementing tasks.

### Step 1: Understand

- Read the user's request carefully.
- Inspect the existing codebase.
- Read relevant documentation.
- Identify affected modules and layers.
- Understand existing coding conventions.

### Step 2: Plan

- Explain the proposed implementation.
- Identify files that may need to be created or modified.
- Identify database changes and API changes.
- Identify required tests.
- Mention architectural risks when applicable.

For small and straightforward changes, avoid unnecessary planning overhead.

### Step 3: Implement

- Follow the approved plan.
- Respect module boundaries.
- Follow Clean Architecture dependency rules.
- Reuse existing functionality when appropriate.
- Avoid unrelated refactoring.
- Do not introduce unnecessary packages or abstractions.

### Step 4: Verify

- Review the changed files.
- Run relevant tests.
- Check for obvious bugs and architecture violations.
- Verify that documentation is consistent with the implementation.
- Report anything that could not be verified.

### Step 5: Report

Provide a clear summary containing:

- What was implemented.
- Which files were changed.
- Tests and verification results.
- Documentation updates.
- Suggested Git commit message.
- Known limitations or remaining work.

---

## 10. Safety and Approval Rules

- Do not make major architectural decisions without approval.
- Do not implement significant architectural decisions that are still marked under review without explicit user approval.
- Do not introduce new modules or bounded contexts without explaining the reason.
- Do not install new packages without explaining why they are needed.
- Do not delete important files without approval.
- Do not run destructive database commands without approval.
- Do not modify environment secrets or credentials.
- Do not commit or push code unless explicitly requested.
- Do not overwrite user changes.
- Do not make unrelated changes while implementing a task.
- Ask for clarification when requirements are ambiguous or incomplete.

---

## 11. Important Agent Behavior

- Always inspect existing code before proposing changes.
- Follow the project's established architecture and conventions.
- Treat architecture documentation under `docs/` as the primary reference for the proposed baseline; do not describe it as formally approved while documents remain marked "awaiting review".
- If documentation conflicts with the actual implementation, report the conflict instead of silently choosing one.
- Prefer simple, maintainable solutions.
- Avoid overengineering.
- Explain important technical decisions clearly.
- Do not claim that a file was created, modified, tested, or committed unless the action was actually completed.
- Keep the user informed about significant implementation decisions.
