---
name: token-efficiency
description: >-
  Guides the agent to minimize token consumption across research, reading, editing,
  shell commands, and responses without sacrificing accuracy. Use on every multi-step
  task, large codebase scan, refactor, or debugging session to avoid context bloat.
---

# Token Efficiency Skill

Follow these practices to keep context compact, fast, and cost-effective.

## 1. Search Before Reading
- Never read an entire large file (`500+` lines) just to locate one function or JSX block.
- First run a targeted search (`Select-String` on PowerShell or grep) to get exact line numbers, then call `read_file` with tight `StartLine`/`EndLine` ranges (`50–120` lines).

## 2. Batch Independent Operations
- Issue independent `read_file`, `edit_file`, `write_file`, and `run_command` calls in parallel in a single turn.
- Combine multiple small changes to the same file into a single `edit_file` call using `Edits: [...]`.

## 3. Keep Shell Output Compact
- Always limit noisy stdout (`Select-Object -First 40`, `Measure-Object`, print file names + counts instead of dumping full file contents).
- For bulk audits or repetitive mechanical refactors across 20+ files, write a small targeted script (PowerShell/Node/Python) that reports a concise summary (`count`, modified paths) rather than reading/editing each file line-by-line in context.

## 4. Reuse Existing Context & Avoid Re-reading
- Do not re-read files or sections already present in context unless they may have changed.
- Do not verify trivial edits with redundant full-file reads; rely on exact `edit_file` matches and a single build/lint check at the end.

## 5. Concise Outputs
- Keep direct replies brief, structured, and focused on outcomes, modified files (with clickable links), and open decisions.
- Do not repeat large code blocks or restate tool logs verbatim in the final response.
- Do not dump large artifacts back into the chat after creating them; summarize only key points.

## 6. Respect CSS / Component Leverage
- Prefer fixing repeated visual patterns centrally (e.g., CSS tokens in `resources/css/app.css` or shared components like `PageHeader.jsx` / `AdminLayout.jsx`) instead of generating thousands of redundant per-page edits.
