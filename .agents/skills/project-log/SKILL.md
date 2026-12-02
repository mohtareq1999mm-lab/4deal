---
name: project-log
description: "Read and update the project memory file docs/agent/PROJECT_LOG.md. Use at the start of every session to learn what happened in this project, and after every action that changes files, config, dependencies, CI, tooling, ClickUp or GitHub state."
---

# Project log

`docs/agent/PROJECT_LOG.md` is the memory of this project. It replaces scanning the whole repo in a new session.

## Start of a session

Read `docs/agent/PROJECT_LOG.md` first. Use its "Current state" section and the latest log entries to learn the stack, what exists, and what is open. Read other files only for the task at hand.

## After every change

Before you finish the reply, append one line to the end of the `## Log` section:

`- YYYY-MM-DD: what changed and why. Files: path, path. Result: what was verified.`

- Log failed attempts and open problems too.
- Never edit or delete old entries, except to correct a wrong fact.
- Update "Current state" when a fact there stops being true.
- Never write secrets, tokens or personal data.
- Use plain sentences, not caveman style: this file is persisted documentation.
