# Team Rules – Gestion des frais de déplacement

Stack: PHP + MySQL + Apache, MVC structure. Team of 4 developers (one is also Scrum Master). 4 sprints of 1 week.

**Golden rule: `main` always works. Nobody pushes to it directly.**

---

## 1. Working technique: GitHub Flow + "one story, one owner"

1. **One story = one owner.** The owner (not the whole team) is responsible for getting that story to "Done". Others can take sub-tasks, but the owner coordinates and merges.
2. **One task/story = one branch = one Pull Request (PR).**
3. **Short-lived branches**: maximum 2 days. If it is longer, the task is too big: split it.
4. **Every PR is reviewed by a teammate** before merging. Nobody merges their own PR without approval.
5. **Work in vertical slices**: finish a feature from form to database (e.g. "login works") rather than "all the HTML first, all the PHP later".
6. **Foundations first.** In Sprint 1, TS-01 (repo + MVC skeleton) and TS-02 (database script) are merged **by the end of day 2**. Everyone else builds on them.
7. **Agree on interfaces before coding in parallel.** If two people work on the same story (e.g. T-010 form and T-011 PHP for US-01), first write down in the PR/issue: form field names, session keys, function names. 10 minutes of talking saves hours of conflicts.
8. **Pair on hard parts** (security, access control, validation workflow). One types, one reviews live. Rotate pairs each sprint.

---

## 2. Branches

| Branch | Purpose |
|---|---|
| `main` | Stable, demo-ready code. Protected. |
| `feature/US-01-login` | New feature for a user story |
| `tech/TS-02-database` | Technical story |
| `fix/US-07-date-validation` | Bug fix |

Naming: `type/STORY-ID-short-description`, lowercase, words separated by `-`.

## 3. Commits

Small and frequent. Format: `STORY-ID: what you did` (imperative, English or French, but **one language for the whole team**).

```
US-01: add login form
US-01: check password with password_verify
TS-04: add PDO helper with prepared statements
fix US-07: end date must be >= start date
```

Never: `update`, `fix`, `stuff`, `final`, `final2`.

## 4. Daily Git routine

```bash
# Start of your work session
git checkout main
git pull
git checkout feature/US-01-login
git merge main            # bring in what others merged

# During work (commit often)
git add .
git commit -m "US-01: add login form"
git push -u origin feature/US-01-login
```

- Pull `main` **at least once a day** and before opening a PR.
- Never `git push --force`.
- Before `git add .`, run `git status` to check what you are adding.

## 5. Pull Requests

1. Push your branch, open a PR on GitHub **into `main`**.
2. Title: `US-01: Login` – link the issue (`Closes #12`).
3. Fill in the checklist (template below).
4. Ask a teammate for review in the group chat. **Review within 24 h** (same day during the sprint if possible).
5. Reviewer: read the code, run it locally, check acceptance criteria. Comment kindly and precisely ("this query is not prepared, please use PDO"), then **Approve** or **Request changes**.
6. After approval, the author merges with **Squash and merge** and deletes the branch.

**Keep PRs small** (ideally under ~300 changed lines). A big PR gets a bad review.

### PR template (`.github/pull_request_template.md`)

```markdown
## What does this PR do?
Story: US-XX / TS-XX  –  Closes #

## How to test
1.
2.

## Checklist (Definition of Done)
- [ ] Acceptance criteria of the story are met
- [ ] Rights are checked **server-side** (role + owner of the resource)
- [ ] SQL uses prepared statements (PDO), passwords use password_hash()
- [ ] Error cases tested (invalid data, forbidden access, empty list)
- [ ] No password, `.env` or personal config committed
- [ ] If the database changed: `database/schema.sql` updated and team informed
- [ ] Code reviewed by another member
```

## 6. Protect `main` (do this today – repo owner)

GitHub → **Settings → Branches → Add branch ruleset** (or protection rule) for `main`:

- ✅ Require a pull request before merging
- ✅ Require **1 approval**
- ✅ Dismiss stale approvals when new commits are pushed
- ✅ Block force pushes and branch deletion
- ✅ Apply to administrators too
- Settings → General → Pull Requests: enable **Squash merging**, disable the others, enable **Automatically delete head branches**

## 7. Conflict-prevention rules (PHP / MVC specific)

- **Shared files** (router/index, layout/template, config, `functions` or access-control helper, `schema.sql`) have **one owner per sprint**. If you need a change there, ask the owner or make a tiny PR just for that change and merge it fast.
- One controller/model/view file per feature: avoid two people editing the same file at the same time. Say it in the chat if you must.
- **Database**: the single source of truth is `database/schema.sql` + `database/seed.sql` (test data). Change the schema only via PR, announce it in the chat, and everyone re-imports after pulling.
- **Config**: commit `config/config.example.php`; each person has their own `config/config.php` (ignored by Git) with their local MySQL login.
- **Uploads** (justificatifs) are never committed. Keep an empty `uploads/.gitkeep`.

### `.gitignore` (minimum)

```
config/config.php
.env
uploads/*
!uploads/.gitkeep
vendor/
.vscode/
.idea/
*.log
.DS_Store
```

## 8. Link GitHub to Scrum

- Use **GitHub Projects** with columns: `Backlog | Sprint To do | In progress | In review | Done`.
- Create **one Issue per user story** (copy ID, story and acceptance criteria from the Excel), label `US` / `TS`, `Must/Should/Could`, `Sprint 1…4`, and a milestone per sprint.
- Tasks of the Sprint Backlog (T-001…) = checkboxes inside the issue.
- A story moves to **Done** only when: PR merged + Definition of Done checked + shown at the Sprint Review and accepted by the PO.
- Keep the Excel (`Statut`, `Restant (h)`) updated at the Daily.

## 9. Sprint rhythm (1 week)

| Day | What |
|---|---|
| Day 1 | Planning (1 h): pick stories, assign owners, split into tasks. Foundations merged by end of day 2. |
| Daily (15 min, standing) | Done yesterday / doing today / blocked. Update the board. Say which PR needs a review. |
| Mid-sprint (day 3) | Refinement (30 min) for the next sprint's stories. Everything not started yet is at risk: tell the Scrum Master. |
| Day 4 | **Code freeze for new features**: only finish, fix, test. |
| Last day | Review (45 min, demo from `main` on a clean database) + Retrospective (30 min, 1 to 3 actions). |

## 10. Team agreements

- Blocked for more than 30 minutes? **Ask.** No one is judged for asking.
- A review request is the top priority after finishing your current commit.
- The Scrum Master facilitates and unblocks; he/she does not give orders.
- Disagreement on a technical choice? Timebox 10 minutes, then decide by vote and write it in the README.
- Questions about requirements go to the Product Owner (see sheet "Règles et questions").
