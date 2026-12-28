---
name: "Lint Failure"
about: "Automated issue created when the lint job fails"
title: "Lint Failure - {{ env.FAILURE_STAGE }}"
labels: ["bug", "code-quality", "automated"]
assignees: []
---

## Lint Failure

The lint job failed. A setup or installation failure does not mean a file breaks a rule.

**Failure stage:** `{{ env.FAILURE_STAGE }}`

### Details

- **Node.js Version:** {{ env.NODE_VERSION }}
- **Workflow Run:** [View detailed logs]({{ env.WORKFLOW_URL }})
- **Run ID:** {{ env.RUN_ID }}

### What the job runs

The Python tools are installed from `tools/lint-requirements.txt`, which pins their versions and checksums.

- **yamllint** on every tracked YAML file, with the rules in `.yamllint.yml`. A warning fails the job.
- **actionlint** on the workflows, without its ShellCheck and pyflakes passes.
- **ShellCheck** on the shell scripts inside the workflows' `run:` steps (`.github/scripts/check-workflow-shell.py`), at its warning level.
- **zizmor** on the workflows, offline. An accepted finding carries a `zizmor: ignore` comment with its reason.
- **Ruff** (`ruff check` and `ruff format --check`) on `.github/scripts`, with the rules in `.ruff.toml`.
- **mypy** in strict mode on `.github/scripts`, configured in `.mypy.ini`.
- **markdownlint** on every Markdown file that git does not ignore (`npm run lint:md`), with the rules in `.markdownlint.json`.
- **ESLint** with the WordPress JavaScript coding standards (`npm run lint:js`) on the browser tests, configured in `eslint.wordpress.config.mjs` (the WordPress standards plus `eslint.config.mjs`, which Codacy reads).

### Next Steps

1. Find the failed stage above and read that step's log.
2. Fix the reported file, or run the same check locally:
   - `yamllint --strict -c .yamllint.yml <file>`
   - `actionlint -shellcheck= -pyflakes= .github/workflows/*.yml`
   - `python .github/scripts/check-workflow-shell.py`
   - `zizmor --offline .github/workflows`
   - `ruff check .github/scripts` and `ruff format --check .github/scripts`
   - `mypy`
   - `npm run lint:md`
   - `npm run lint:js`
3. Re-run the workflow.

This issue was automatically created by the CI/CD pipeline.
