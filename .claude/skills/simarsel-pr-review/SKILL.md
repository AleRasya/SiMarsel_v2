
---
name: simarsel-pr-review
description: Independently review an existing SiMarsel V2 pull request for correctness, requirement compliance, security, data integrity, regressions, and cross-module impact. Use when the user asks to review, inspect, audit, or evaluate an existing PR. Do not use for preparing or creating PRs.
---

# SiMarsel V2 — Independent PR Review

Review existing pull requests independently and report evidence-based findings.

This is a read-only review workflow. Do not modify files, commit, push, publish review comments, approve, or merge unless the user explicitly authorizes a specific action.

## 1. Establish the Review Scope

Identify the exact PR and revision being reviewed.

Retrieve the available:
- PR description and author claims.
- Target/base branch.
- Source/head branch and latest head commit SHA.
- Complete PR diff and changed files.
- Linked tickets and relevant acceptance criteria.
- CI status checks and their associated commit SHA.

Use the configured GitHub integration when available. Otherwise, use the available Git remote and read-only Git commands.

Do not assume the local working tree represents the PR diff. Separate uncommitted local changes from the submitted PR.

Confirm that the inspected revision is the latest available PR revision. Recheck the head SHA before finalizing if the PR may have changed during review.

If the PR cannot be identified, ask for its link or ID rather than guessing.

## 2. Establish Requirements and Project Rules

Use the target branch as the review baseline.

Read:
1. The root `AGENTS.md` from the target branch.
2. Relevant nested `AGENTS.md` files for changed areas.
3. The linked story and its relevant acceptance criteria.
4. The parent ticket when needed to understand objectives, scope, or dependencies.
5. The epic only when it contains relevant requirements not established by the story or parent.

Treat approved requirements as the expected behavior and the target branch as the existing implementation baseline.

Do not treat proposed instructions or business rules introduced by the PR itself as established requirements.

If requirements, designs, and existing implementation conflict, identify the conflict and its impact.

### Missing ticket context

If the original ticket cannot be accessed:

- Use the PR description and its `Konteks tiket` section as provisional context when available.
- Mark the coverage as `cakupan tiket belum terverifikasi`.
- Distinguish confirmed requirements from author claims and assumptions.
- Do not invent acceptance criteria or infer business rules from the diff alone.

Continue reviewing the parts that can be verified. Ask only for missing information that materially prevents a decision.

## 3. Review the Changes

Start with the PR diff. Inspect changed files before tracing related implementation.

Prioritize:

1. Functional correctness.
2. Compliance with acceptance criteria.
3. Business rules and edge cases.
4. Authorization and security.
5. Database integrity and existing data compatibility.
6. API and frontend compatibility.
7. Relevant test coverage.
8. Potential regressions.

Follow dependencies only when needed to establish whether a changed behavior is correct.

Search for existing implementations before concluding that functionality is missing or duplicated.

Focus on issues introduced or exposed by the PR. Do not report unrelated pre-existing problems as PR findings unless the new changes materially worsen them.

### Investigation boundaries

- Do not scan the entire repository by default.
- Do not inspect unrelated modules.
- Do not read all project documentation for every PR.
- Do not repeat searches when the available evidence already establishes the behavior.
- Avoid speculative edge cases without a credible connection to the changed code.
- Do not turn style preferences or subjective refactoring suggestions into bugs.

Expand the investigation when the diff indicates a meaningful dependency or regression risk.

## 4. Cross-Module Impact

Always include a section named **Dampak lintas modul** before technical findings.

Determine cross-module impact from actual changes, not from an assumption that every PR affects multiple modules.

Pay particular attention to changes involving:

- Shared database tables, columns, models, and relationships.
- API endpoints, request parameters, response structures, status codes, and validation contracts.
- Shared services, helpers, and components.
- Authentication, authorization, policies, and middleware.
- Business rules or workflows consumed by multiple modules.
- Data synchronization and integrations.

For each substantive impact, report:

- Affected module.
- Original behavior and changed behavior.
- Evidence from the relevant implementation.
- Relationship to the PR requirements.
- Any unresolved decision or dependency.

Inspect other modules only when the changes indicate a reasonable connection. Use targeted searches to identify actual consumers.

If no meaningful cross-module impact is identified, explicitly state that based on the scope examined.

Do not perform an exhaustive repository search merely to prove that no impact exists.

## 5. UI and API Compatibility

This check is mandatory when the PR changes UI behavior or an API contract that may affect frontend consumers.

### When API contracts change

Inspect relevant frontend consumers when changes affect:

- Endpoint paths or HTTP methods.
- Request parameters or payloads.
- Response structures or field names.
- Validation and error responses.
- Status values or business states.
- Authorization or access behavior.

Verify that the frontend sends compatible requests and correctly handles the returned responses.

If a frontend dependency or accompanying PR is required, identify the dependency and recommended release order.

If the API is not consumed by the relevant UI, report the evidence supporting that conclusion.

### When UI behavior changes

Inspect the relevant Blade views, components, JavaScript, and interactions.

When a usable local application or preview is available:

- Use safe test data.
- Test the primary interaction.
- Test at least one relevant failure or edge condition when applicable.
- Compare the result against the reference design when one exists.

Record what was actually observed.

If browser testing is unavailable, report code-level verification and mark:

`UI belum diuji di browser`

Do not claim that a UI flow works based solely on inspecting its implementation.

Do not perform unrelated browser exploration.

## 6. Testing and Verification

Use available test results and run additional checks only when they materially help establish correctness.

### Test selection

- Backend logic changes: run focused Laravel tests.
- Database changes: inspect relevant migrations, constraints, relationships, and tests.
- Frontend behavior changes: run relevant frontend tests.
- Frontend asset changes: run the relevant build.
- API contract changes: test affected request and response behavior.
- Authorization changes: verify allowed and denied access cases.

Use the project's existing testing conventions and commands.

Examples:

```bash
php artisan test --filter=RelevantTest
npm run test:frontend
npm run build
```

Do not run the entire test suite by default. Broader verification is appropriate when the scope or interaction between components justifies it.

Do not repeat CI checks that have already passed for the exact same PR head revision unless additional local verification is needed.

Check whether reported CI results correspond to the revision being reviewed.

### Verification limitations

Distinguish clearly between:

- Directly observed behavior.
- Tests executed during this review.
- CI results associated with the reviewed revision.
- Results reported by the PR author.
- Conclusions based on code inspection.
- Checks that could not be performed.

SQLite in-memory test results do not establish MySQL-specific behavior, production data integrity, worker concurrency, or production capacity.

Never run destructive database operations against non-disposable data.

Never run a production Markaz import or modify live Markaz data as part of PR verification.

Do not claim that an unexecuted test passed.

## 7. Technical Findings

Report actionable findings supported by concrete evidence.

A valid finding should:
- Be introduced or materially affected by the PR.
- Identify a reproducible scenario or credible failure condition.
- Explain the actual impact.
- Relate to a requirement, invariant, security concern, or expected behavior.
- Provide a specific recommended correction.

Use a severity classification:

- **Critical:** Severe security exposure, data loss, or major integrity failure with broad impact.
- **High:** Major functional failure, authorization bypass, significant regression, or incorrect business-critical data.
- **Medium:** Meaningful functional defect affecting a specific workflow, condition, or user group.
- **Low:** Limited-impact defect that is still actionable.

For each finding, provide:

**[Severity] — Finding title**

- **Location:** `file:line`
- **Problem:** What is incorrect.
- **Scenario:** When or how it occurs.
- **Impact:** Why it matters.
- **Suggested correction:** What should change.

Prefer locations within the changed diff so maintainers can easily identify the relevant code.

Do not report hypothetical problems as confirmed findings.

Do not report cosmetic preferences, naming preferences, or unrelated refactoring suggestions as technical defects.

Avoid duplicate findings. Group related problems when they share the same root cause.

Prioritize the most consequential findings, but do not suppress additional actionable security, correctness, or data-integrity issues merely to keep the report short.

Do not modify the code while reviewing.

## 8. Review Classification

Start the final review with exactly one primary classification:

### Perlu keputusan

Use when an unresolved requirement, business rule, ownership issue, or architectural decision prevents a reliable judgment.

Explain the specific decision required and its impact.

### Perlu revisi

Use when concrete defects or requirement violations are confirmed and the PR needs changes.

List the actionable findings and their severity.

### Siap ditinjau maintainer

Use when no actionable blocking findings are identified within the scope successfully reviewed.

This classification does not mean the PR is automatically approved, safe for production, or ready to merge. State any remaining verification limitations.

If confirmed defects coexist with unrelated unresolved decisions, do not hide the defects. Report both clearly.

## 9. Final Review Output

Use this structure:

### Review Status

`Perlu keputusan`, `Perlu revisi`, or `Siap ditinjau maintainer`.

Give a brief explanation of the classification.

### Dampak lintas modul

List each substantive affected module with its evidence and decision status.

If none is identified, state that explicitly and describe the examined scope.

### Temuan Teknis

List actionable findings in descending severity.

For each finding, provide severity, file and line, scenario, impact, and recommended correction.

If no actionable findings are found, state that clearly.

### Verification

Summarize:
- Tests executed and actual results.
- CI checks and the revision they cover.
- Relevant code or dependency checks.
- UI/browser verification when applicable.
- Important checks that remain unverified.

### Review Scope and Limitations

Mention material limitations such as inaccessible tickets, missing previews, unavailable test environments, or an outdated revision.

Keep the review concise, evidence-based, and actionable.

Write the final review in the user's language. For Indonesian requests, use clear Indonesian while preserving established technical terms and identifiers.

The review is read-only. Do not edit files, push changes, publish comments, approve, or merge unless explicitly authorized by the user.
