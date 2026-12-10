---
name: "End-to-End Test Failure"
about: "Automated issue created when the end-to-end browser tests fail"
title: "End-to-End Test Failure - {{ env.BROWSER }} / {{ env.FAILURE_STAGE }}"
labels: ["bug", "testing", "automated"]
assignees: []
---

## End-to-End Test Failure

The end-to-end test job failed. A failure while installing the browser or starting the test site does not mean the plugin is broken.

**Failure stage:** `{{ env.FAILURE_STAGE }}`

### Details

- **Browser:** {{ env.BROWSER }}
- **Node.js Version:** {{ env.NODE_VERSION }}
- **Test Date:** {{ date | date('YYYY-MM-DD HH:mm:ss') }}
- **Workflow Run:** [View detailed logs]({{ env.WORKFLOW_URL }})
- **Run ID:** {{ env.RUN_ID }}

### What the job runs

`tests/e2e/docker-site.sh` starts a disposable WordPress site with MariaDB in Docker, with WooCommerce, Secure Custom Fields, this plugin, and an invented old-site fixture. Then:

- `tests/e2e/autoload.browser.js` drives the Autoloaded Options tab and the WP-CLI rescue of both features.
- `tests/e2e/postmeta.browser.js` drives the Post Meta tab, with products added through the editor, the REST API, WP-CLI, and duplication.
- `tests/e2e/compat-check.php` checks exact autoload flags, `LIKE` escaping, and checksums of every option value and meta row.

The run's artifact holds each test's results file, the database check output, and a screenshot of any page where a test stopped.

### Next Steps

1. Find the failed stage above and read that step's log.
2. If a check failed, read its `FAIL` line in the results file; it names the check and what the page showed.
3. Run the same test locally (see `tests/e2e/README.md`), fix the code or the test, then re-run the workflow.

This issue was automatically created by the CI/CD pipeline.
