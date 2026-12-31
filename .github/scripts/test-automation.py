#!/usr/bin/env python3
"""Standard-library regression fixtures, executed by GitHub's package-check job."""

# These fixtures do not bootstrap WordPress or replace workflow-generated PHP tests.
# All mutation is confined to a temporary fixture repository on the runner.
# Processes use system tools in /usr/bin on the Ubuntu runner/WSL target; PATH
# overrides select only intentional command substitutes inside extracted shell steps.

from __future__ import annotations

import contextlib
import importlib.util
import io
import json
import os
import re
import shutil

# Each invocation below uses a system executable and reviewed fixture inputs.
import subprocess  # nosec B404
import tempfile
import textwrap
import unittest
import warnings
from pathlib import Path
from typing import TYPE_CHECKING
from unittest.mock import patch
from zipfile import ZipFile, ZipInfo

if TYPE_CHECKING:
    from types import ModuleType


def load_helper(filename: str) -> ModuleType:
    """Load a script of this directory as a module; its name has hyphens, so it cannot be imported."""
    spec = importlib.util.spec_from_file_location(filename, Path(__file__).with_name(filename))
    if spec is None or spec.loader is None:
        raise ImportError(f"Cannot load {filename}.")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


metadata = load_helper("check-wordpress-tested-up-to.py")
package = load_helper("check-plugin-package.py")
disposable = load_helper("check-disposable-domains.py")
support = load_helper("update-software-support.py")
WORKFLOWS = Path(__file__).resolve().parents[1] / "workflows"


def workflow_step(filename: str, name: str) -> str:
    """Read a named inline shell step, so fixtures exercise the shipped logic."""
    section = (WORKFLOWS / filename).read_text().split(f"      - name: {name}\n", 1)[1]
    section = section.split("\n      - name:", 1)[0]
    return textwrap.dedent(section.split("        run: |\n", 1)[1])


def successful_quality_jobs() -> list[dict[str, str]]:
    """Build completed job fixtures from the compatibility workflow's names."""
    workflow = (WORKFLOWS / "wp-compatibility-test.yml").read_text()
    names = [name for name in re.findall(r"^    name: (.+)$", workflow, re.MULTILINE) if "${{" not in name]
    # These jobs run only after a failure, so they are not quality jobs.
    names.remove("Report failed Plugin Check")
    names.remove("Report failed WordPress tests")
    names += [
        f"Test WordPress {wp} with PHP {php} (highest deps)"
        for php in ("8.3", "8.4", "8.5")
        for wp in ("7.0", "latest", "nightly")
    ]
    names.append("Test WordPress latest with PHP 8.3 (lowest deps)")
    return [{"name": name, "status": "completed", "conclusion": "success"} for name in names]


def first_group(pattern: str, text: str) -> str:
    """Return the first group of a pattern, which must match."""
    match = re.search(pattern, text, re.DOTALL)
    if match is None:
        raise AssertionError(f"Pattern not found: {pattern}")
    return match.group(1)


class AutomationTests(unittest.TestCase):
    def setUp(self) -> None:
        self.temporary = tempfile.TemporaryDirectory(prefix="es-optimizer-automation-")
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        previous = Path.cwd()
        os.chdir(self.root)
        self.addCleanup(os.chdir, previous)
        # Fixed Git arguments in this test's temporary repository.
        subprocess.run(["/usr/bin/git", "init", "--quiet"], check=True)  # nosec B603
        self.write("enginescript-site-optimizer.php", "<?php\n/**\n * Tested up to: 6.8\n */\n")
        self.write("readme.txt", "=== Fixture ===\nTested up to: 6.8\n\nTested up to: historical prose\n")
        self.write("README.md", "Tested up to: historical prose\n")
        self.write(".private/review.md", "Tested up to: historical prose\n")
        # Fixed fixture filenames after --, never caller-supplied options.
        subprocess.run(  # nosec B603
            ["/usr/bin/git", "add", "--", "enginescript-site-optimizer.php", "readme.txt", "README.md"],
            check=True,
        )

    def write(self, name: str, content: str) -> None:
        path = self.root / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")

    def findings(self) -> list[dict[str, object]]:
        entries: list[dict[str, object]] = metadata.find_tested_up_to_entries(set())
        return entries

    def test_metadata_changes_only_authoritative_headers(self) -> None:
        findings = self.findings()
        self.assertEqual(1, len(findings))
        before = {
            name: (self.root / name).read_bytes()
            for name in ("enginescript-site-optimizer.php", "README.md", ".private/review.md")
        }
        self.assertEqual(["readme.txt"], metadata.update_tested_up_to_entries(findings, "9.9"))
        self.assertEqual([], metadata.get_failures("9.9", self.findings()))
        for name, content in before.items():
            self.assertEqual(content, (self.root / name).read_bytes())
        self.assertIn("Tested up to: historical prose", (self.root / "readme.txt").read_text())
        self.assertEqual([], metadata.update_tested_up_to_entries(self.findings(), "9.9"))

    def test_invalid_metadata_is_not_rewritten(self) -> None:
        self.write("readme.txt", "Tested up to: invalid label\n\n")
        before = {path: path.read_bytes() for path in metadata.METADATA_PATHS}
        with (
            patch.object(metadata, "WORDPRESS_LATEST_VERSION", "9.9"),
            patch("sys.argv", ["metadata", "--fix"]),
            self.assertRaises(ValueError),
        ):
            metadata.main()
        for path, content in before.items():
            self.assertEqual(content, path.read_bytes())

    def test_duplicate_missing_untracked_and_linked_metadata_fail(self) -> None:
        for content in ("Tested up to: 6.8\nTested up to: 6.8\n\n", "No header\n\n"):
            self.write("readme.txt", content)
            with self.assertRaises(ValueError):
                self.findings()
        self.write("readme.txt", "Tested up to: 6.8\n\n")
        # Fixed fixture path; only this temporary repository's index is changed.
        subprocess.run(  # nosec B603
            ["/usr/bin/git", "rm", "--cached", "--force", "--quiet", "--", "readme.txt"], check=True
        )
        with self.assertRaises(ValueError):
            self.findings()
        # Restore the same fixed fixture path, after the option delimiter.
        subprocess.run(["/usr/bin/git", "add", "--", "readme.txt"], check=True)  # nosec B603
        (self.root / "readme.txt").unlink()
        (self.root / "readme.txt").symlink_to("README.md")
        with self.assertRaises(ValueError):
            self.findings()

    def test_release_offer_validation(self) -> None:
        cases = [
            ([], False),
            (["9.9", "9.8"], False),
            (["invalid"], False),
            (["9.9.1"], True),
            (["9.9.1", "9.9.1"], True),
        ]
        for versions, valid in cases:
            with self.subTest(versions=versions), patch.object(metadata, "WORDPRESS_LATEST_VERSION", None):
                self.write(
                    "wordpress-version-check.json",
                    json.dumps({"offers": [{"response": "upgrade", "current": version} for version in versions]}),
                )
                if valid:
                    self.assertEqual("9.9", metadata.get_latest_wordpress_major_minor())
                else:
                    with self.assertRaises((ValueError, RuntimeError)):
                        metadata.get_latest_wordpress_major_minor()

    def test_annotation_and_version_validation(self) -> None:
        self.assertEqual("9.9", metadata.normalize_major_minor("9.9.1"))
        with self.assertRaises(ValueError):
            metadata.normalize_major_minor("9.9\n::error::injected")
        self.assertEqual("a%0Ab%25", metadata.escape_github_command_data("a\nb%"))

    def test_release_requires_exact_commit_and_every_quality_job(self) -> None:
        script = workflow_step("release.yml", "Require successful quality checks for this commit")
        run_filter = first_group(r"RUN_ID=\$\(jq\b.*?'\n(.*?)\n\s*' \"\$RUNNER_TEMP/quality-runs.json\"\)", script)
        jobs_filter = first_group(r"jq -e '\n(.*?)\n\s*' \"\$RUNNER_TEMP/quality-jobs.json\"", script)
        run = {
            "id": 1,
            "head_sha": "abc",
            "head_branch": "main",
            "head_repository": {"full_name": "fixture/repo"},
            "event": "push",
            "status": "completed",
            "conclusion": "success",
        }

        def accepts_run(runs: list[dict[str, object]]) -> bool:
            # Program comes from our fixed workflow step; JSON enters as stdin data.
            result = subprocess.run(  # nosec B603
                [
                    "/usr/bin/jq",
                    "-er",
                    "--arg",
                    "sha",
                    "abc",
                    "--arg",
                    "repo",
                    "fixture/repo",
                    "--arg",
                    "branch",
                    "main",
                    run_filter,
                ],
                input=json.dumps({"workflow_runs": runs}),
                text=True,
                capture_output=True,
                check=False,
            )
            return result.returncode == 0

        self.write("bin/jq", "#!/bin/sh\nexit 97\n")
        (self.root / "bin/jq").chmod(0o700)
        with patch.dict(os.environ, PATH=f"{self.root / 'bin'}:{os.environ['PATH']}"):
            self.assertTrue(accepts_run([run]))
        self.assertTrue(accepts_run([dict(run, event="workflow_dispatch")]))
        self.assertFalse(accepts_run([]))
        for changes in (
            {"head_sha": "other"},
            {"event": "pull_request"},
            {"head_branch": "other"},
            {"head_repository": {"full_name": "fork/repo"}},
            {"conclusion": "failure"},
            {"conclusion": "cancelled"},
            {"status": "queued"},
            {"status": "in_progress"},
        ):
            self.assertFalse(accepts_run([dict(run, **changes)]))
        self.assertFalse(accepts_run([run, dict(run, id=2, conclusion="failure")]))
        self.assertFalse(accepts_run([run, dict(run, id=2, status="in_progress", conclusion=None)]))
        jobs = successful_quality_jobs()

        def accepts_jobs(records: list[dict[str, str]]) -> bool:
            # Repository-owned jq program; job records remain separate JSON data.
            return (
                subprocess.run(  # nosec B603
                    ["/usr/bin/jq", "-e", jobs_filter],
                    input=json.dumps([{"jobs": records}]),
                    text=True,
                    capture_output=True,
                    check=False,
                ).returncode
                == 0
            )

        self.assertEqual(20, len(jobs))
        with patch.dict(os.environ, PATH=f"{self.root / 'bin'}:{os.environ['PATH']}"):
            self.assertTrue(accepts_jobs(jobs))
        for index in range(len(jobs)):
            self.assertFalse(accepts_jobs(jobs[:index] + jobs[index + 1 :]))
            for conclusion in ("skipped", "failure", "cancelled"):
                changed = [dict(job) for job in jobs]
                changed[index]["conclusion"] = conclusion
                self.assertFalse(accepts_jobs(changed))
        self.assertFalse(accepts_jobs([*jobs, jobs[0]]))

    def test_release_gate_uses_tested_commit_and_explains_rejections(self) -> None:
        script = workflow_step("release.yml", "Require successful quality checks for this commit")
        self.write(
            "bin/gh",
            '#!/bin/sh\nprintf "%s\\n" "$@" >> "$FIXTURE_GH_ARGS"\n'
            'case "$*" in\n'
            '  *actions/workflows/wp-compatibility-test.yml/runs*) cat "$FIXTURE_RUNS" ;;\n'
            '  *actions/runs/1/jobs*) cat "$FIXTURE_JOBS" ;;\n'
            "  *) exit 92 ;;\nesac\n",
        )
        self.write(
            "bin/git",
            '#!/bin/sh\n[ "$1" = rev-parse ] || exit 92\n'
            '[ -n "$FIXTURE_TAG_SHA" ] || exit 1\nprintf "%s\\n" "$FIXTURE_TAG_SHA"\n',
        )
        for command in ("gh", "git"):
            (self.root / "bin" / command).chmod(0o700)
        run = {
            "id": 1,
            "head_sha": "tested-commit",
            "head_branch": "main",
            "head_repository": {"full_name": "fixture/repo"},
            "event": "push",
            "status": "completed",
            "conclusion": "success",
        }
        jobs = successful_quality_jobs()
        cases: tuple[tuple[str, list[dict[str, object]], list[dict[str, str]], str, bool], ...] = (
            ("ready", [run], jobs, "", True),
            ("missing", [], jobs, "", False),
            ("queued", [dict(run, status="queued", conclusion=None)], jobs, "", False),
            ("running", [dict(run, status="in_progress", conclusion=None)], jobs, "", False),
            ("failed", [dict(run, conclusion="failure")], jobs, "", False),
            ("missing-job", [run], jobs[:-1], "", False),
            ("matching-tag", [run], jobs, "tested-commit", True),
            ("wrong-tag", [run], jobs, "untested-tip", False),
        )
        for label, runs, records, tag_sha, accepted in cases:
            with self.subTest(case=label):
                self.write("fixture-runs.json", json.dumps({"workflow_runs": runs}))
                self.write("fixture-jobs.json", json.dumps([{"jobs": records}]))
                self.write("gh-args", "")
                self.write("step-summary", "")
                env = dict(
                    os.environ,
                    PATH=f"{self.root / 'bin'}:{os.environ['PATH']}",
                    GITHUB_REPOSITORY="fixture/repo",
                    VERSION="1.2.3",
                    GITHUB_SHA="untested-tip",
                    GITHUB_REF_NAME="default-branch",
                    RELEASE_SHA="tested-commit",
                    RELEASE_BRANCH="main",
                    GITHUB_SERVER_URL="https://github.invalid",
                    RUNNER_TEMP=str(self.root),
                    GITHUB_STEP_SUMMARY=str(self.root / "step-summary"),
                    FIXTURE_RUNS=str(self.root / "fixture-runs.json"),
                    FIXTURE_JOBS=str(self.root / "fixture-jobs.json"),
                    FIXTURE_GH_ARGS=str(self.root / "gh-args"),
                    FIXTURE_TAG_SHA=tag_sha,
                )
                # Local command substitutes need no inherited GitHub credentials.
                env.pop("GH_TOKEN", None)
                env.pop("GITHUB_TOKEN", None)
                # Fixed repository-owned shell step; gh/git are local fixture substitutes.
                result = subprocess.run(  # nosec B603
                    ["/usr/bin/bash", "-e", "-o", "pipefail", "-c", script],
                    env=env,
                    capture_output=True,
                    text=True,
                    check=False,
                )
                self.assertEqual(accepted, result.returncode == 0, result.stdout + result.stderr)
                arguments = (self.root / "gh-args").read_text()
                self.assertIn("head_sha=tested-commit\n", arguments)
                self.assertIn("branch=main\n", arguments)
                self.assertNotIn("untested-tip", arguments)
                summary = (self.root / "step-summary").read_text()
                if accepted:
                    self.assertIn("https://github.invalid/fixture/repo/actions/runs/1", summary)
                else:
                    self.assertIn("::error::", result.stdout)
                    self.assertEqual("", summary)

    def test_release_lookup_fails_closed_on_http_and_transport_errors(self) -> None:
        script = workflow_step("release.yml", "Check if release exists")
        self.write("bin/curl", '#!/bin/sh\nprintf "%s" "$FIXTURE_HTTP_STATUS"\nexit "$FIXTURE_CURL_EXIT"\n')
        (self.root / "bin/curl").chmod(0o700)
        self.write("bin/bash", "#!/bin/sh\nexit 97\n")
        (self.root / "bin/bash").chmod(0o700)
        output = self.root / "release-output"
        for status, code, expected in (
            ("200", "0", "true"),
            ("404", "0", "false"),
            ("403", "0", None),
            ("429", "0", None),
            ("500", "0", None),
            ("000", "28", None),
        ):
            with self.subTest(status=status):
                output.write_text("")
                # Dummy token replaces inherited credentials; curl is our local substitute.
                env = dict(
                    os.environ,
                    PATH=f"{self.root / 'bin'}:{os.environ['PATH']}",  # nosec B106
                    GH_TOKEN="fixture-only",  # noqa: S106
                    GITHUB_OUTPUT=str(output),
                    VERSION="1.2.3",
                    GITHUB_API_URL="https://api.invalid",
                    GITHUB_REPOSITORY="fixture/repo",
                    FIXTURE_HTTP_STATUS=status,
                    FIXTURE_CURL_EXIT=code,
                )
                # Execute only the repository's fixed release-lookup step, with fixture data.
                result = subprocess.run(
                    ["/usr/bin/bash", "-e", "-o", "pipefail", "-c", script],  # nosec B603
                    env=env,
                    capture_output=True,
                    text=True,
                    check=False,
                )
                if expected is None:
                    self.assertNotEqual(0, result.returncode)
                    self.assertEqual("", output.read_text())
                else:
                    self.assertEqual(0, result.returncode)
                    self.assertEqual(f"exists={expected}\n", output.read_text())

    def create_package_fixture(self) -> tuple[Path, Path]:
        """Build a valid directory and ZIP for independent package failure cases."""
        for name in (
            "CHANGELOG.md",
            "LICENSE",
            "uninstall.php",
            "includes/admin.php",
            "includes/bootstrap.php",
            "includes/frontend.php",
            "includes/options.php",
            "languages/enginescript-site-optimizer.pot",
        ):
            self.write(name, "fixture\n")
        # The repository's real exclusion list, so the fixture ships what a release ships.
        self.write(".distignore", (WORKFLOWS.parents[1] / ".distignore").read_text(encoding="utf-8"))
        # Only fixed release-fixture filenames/directories follow --.
        subprocess.run(  # nosec B603
            [
                "/usr/bin/git",
                "add",
                "--",
                ".distignore",
                "CHANGELOG.md",
                "LICENSE",
                "uninstall.php",
                "includes",
                "languages",
            ],
            check=True,
        )
        build = self.root / "build" / package.SLUG
        for name, content in package.expected_contents(self.root).items():
            destination = build / name
            destination.parent.mkdir(parents=True, exist_ok=True)
            destination.write_bytes(content)
        archive = self.root / "fixture.zip"
        with ZipFile(archive, "w") as zipped:
            for path in build.rglob("*"):
                if path.is_file():
                    zipped.write(path, f"{package.SLUG}/{path.relative_to(build).as_posix()}")
        return build, archive

    def test_distignore_must_keep_exactly_the_release_allowlist(self) -> None:
        self.create_package_fixture()
        # README.md and CHANGELOG.md are tracked in this fixture and do not ship.
        shipped = [
            "LICENSE",
            "enginescript-site-optimizer.php",
            "includes/admin.php",
            "includes/bootstrap.php",
            "includes/frontend.php",
            "includes/options.php",
            "languages/enginescript-site-optimizer.pot",
            "readme.txt",
            "uninstall.php",
        ]
        self.assertEqual(shipped, sorted(package.expected_contents(self.root)))
        rules = (self.root / ".distignore").read_text(encoding="utf-8")
        # A tracked file that neither list names would ship through .distignore alone.
        self.write("new-tool.json", "{}\n")
        # Fixed fixture filename after --.
        subprocess.run(["/usr/bin/git", "add", "--", "new-tool.json"], check=True)  # nosec B603
        with self.assertRaisesRegex(ValueError, "new-tool.json"):
            package.expected_contents(self.root)
        self.write(".distignore", rules + "/new-tool.json\n")
        self.assertEqual(shipped, sorted(package.expected_contents(self.root)))
        # Inside a shipped directory, a file that the WordPress.org plugin directory
        # does not accept is refused by name, and so is a Markdown file.
        refused = {
            "includes/notes.md": "file type",
            "includes/tool.sh": "file type",
            "languages/library.zip": "file type",
            "includes/archive.phar": "file type",
            "includes/.hidden.php": "hidden",
            "languages/.cache/x.pot": "hidden",
            "includes/two words.php": "space",
            "includes/odd(name).php": "special character",
            # The message names the second of the two files in sorted order.
            "includes/Admin.php": "includes/admin.php (differs from includes/Admin.php only by case",
        }
        for name, reason in refused.items():
            expected = reason if "only by case" in reason else f"{name} ({reason}"
            with self.subTest(name=name):
                self.write(name, "fixture\n")
                # Fixed fixture filenames after --; --force adds names that .distignore-like rules hide.
                subprocess.run(["/usr/bin/git", "add", "--force", "--", name], check=True)  # nosec B603
                try:
                    with self.assertRaisesRegex(ValueError, re.escape(expected)):
                        package.expected_contents(self.root)
                finally:
                    subprocess.run(  # nosec B603
                        ["/usr/bin/git", "rm", "--cached", "--force", "--quiet", "--", name], check=True
                    )
                    (self.root / name).unlink()
                self.assertEqual(shipped, sorted(package.expected_contents(self.root)))
        # A rule that drops a shipped file, and a missing file, are refused too.
        self.write(".distignore", rules + "/new-tool.json\n/languages\n")
        with self.assertRaisesRegex(ValueError, "languages/enginescript-site-optimizer.pot"):
            package.expected_contents(self.root)
        (self.root / ".distignore").unlink()
        with self.assertRaisesRegex(ValueError, "missing"):
            package.expected_contents(self.root)

    def test_package_rejects_missing_extra_changed_and_linked_members(self) -> None:
        build, archive = self.create_package_fixture()
        with contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(9, package.validate_package(self.root, build, archive))
        asset = build / "uninstall.php"
        for replacement in (None, b"changed", "symlink"):
            asset.unlink()
            if replacement == "symlink":
                asset.symlink_to(self.root / "uninstall.php")
            elif isinstance(replacement, bytes):
                asset.write_bytes(replacement)
            with self.assertRaises(ValueError):
                package.validate_package(self.root, build)
            if asset.is_symlink() or asset.exists():
                asset.unlink()
            shutil.copyfile(self.root / "uninstall.php", asset)
        (build / ".private").mkdir()
        (build / ".private/review.md").write_text("must not ship")
        with self.assertRaises(ValueError):
            package.validate_package(self.root, build)

    def test_package_rejects_archive_traversal(self) -> None:
        build, archive = self.create_package_fixture()
        with ZipFile(archive, "a") as zipped:
            zipped.writestr(f"{package.SLUG}/../secret.txt", "must not ship")
        with self.assertRaises(ValueError):
            package.validate_package(self.root, build, archive)

    def test_package_rejects_invalid_archive_members(self) -> None:
        # Check archive-only failures independently of the valid build directory.
        build, archive = self.create_package_fixture()
        expected = package.expected_contents(self.root)
        for mode in ("missing-uninstall", "modified", "symlink", "wrong-root", "private", "duplicate"):
            with self.subTest(mode=mode):
                with ZipFile(archive, "w") as zipped:
                    for name, content in expected.items():
                        if name == "uninstall.php" and mode == "missing-uninstall":
                            continue
                        prefix = "wrong-plugin" if mode == "wrong-root" else package.SLUG
                        info = ZipInfo(f"{prefix}/{name}")
                        if name == "uninstall.php" and mode == "symlink":
                            info.create_system = 3
                            info.external_attr = 0o120777 << 16
                        modified = name == "uninstall.php" and mode == "modified"
                        zipped.writestr(info, b"changed bytes" if modified else content)
                    if mode == "private":
                        zipped.writestr(f"{package.SLUG}/.private/review.md", "must not ship")
                    if mode == "duplicate":
                        with warnings.catch_warnings():
                            warnings.simplefilter("ignore", UserWarning)
                            zipped.writestr(f"{package.SLUG}/uninstall.php", expected["uninstall.php"])
                with self.assertRaises(ValueError):
                    package.validate_package(self.root, build, archive)

    def test_helpers_ignore_git_on_path(self) -> None:
        self.write("bin/git", "#!/bin/sh\nexit 97\n")
        (self.root / "bin/git").chmod(0o700)
        with patch.dict(os.environ, PATH=f"{self.root / 'bin'}:{os.environ['PATH']}"):
            self.assertEqual(1, len(self.findings()))
            build, archive = self.create_package_fixture()
            with contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(9, package.validate_package(self.root, build, archive))

    def test_security_scan_fails_on_each_blocking_pattern(self) -> None:
        script = workflow_step("wp-compatibility-test.yml", "WordPress Security Scan")
        for name in ("admin", "bootstrap", "frontend", "options"):
            self.write(f"includes/{name}.php", "<?php\n")
        self.write("uninstall.php", "<?php\n")
        clean = "<?php\nsettings_fields('fixture'); esc_html('safe'); current_user_can('manage_options');\n"

        def scan(source: str, env: dict[str, str] | None = None) -> subprocess.CompletedProcess[str]:
            self.write(f"{package.SLUG}.php", source)
            # Repository-owned shell step; hostile PHP samples are read as data by grep.
            return subprocess.run(
                ["/usr/bin/bash", "-e", "-o", "pipefail", "-c", script],  # nosec B603
                capture_output=True,
                text=True,
                env=env,
                check=False,
            )

        self.assertEqual(0, scan(clean).returncode)
        for dangerous in (
            "mysqli_query($db, $sql);",
            "echo $_GET['value'];",
            "include $_GET['file'];",
            "eval($input);",
        ):
            with self.subTest(pattern=dangerous):
                result = scan(clean + dangerous + "\n")
                self.assertEqual(1, result.returncode)
                self.assertIn("blocking findings", result.stdout)
        self.write("bin/grep", "#!/bin/sh\nexit 2\n")
        (self.root / "bin/grep").chmod(0o755)
        env = dict(os.environ, PATH=f"{self.root / 'bin'}:{os.environ['PATH']}")
        self.assertEqual(2, scan(clean, env=env).returncode)
        # No application-shaped input means setup failure, never a clean scan.
        (self.root / "uninstall.php").unlink()
        self.assertNotEqual(0, scan(clean).returncode)


class DisposableDomainTests(unittest.TestCase):
    """The monthly update of the shipped disposable-domain list."""

    PROVIDERS = (
        "<?php\nfunction es_optimizer_users_common_providers(): array {\n"
        "\treturn [\n\t\t'gmail.com',\n\t\t'outlook.com',\n\t];\n}\n"
    )

    def setUp(self) -> None:
        self.temporary = tempfile.TemporaryDirectory(prefix="es-optimizer-disposable-")
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        previous = Path.cwd()
        os.chdir(self.root)
        self.addCleanup(os.chdir, previous)
        (self.root / "includes" / "data").mkdir(parents=True)
        (self.root / "includes" / "users.php").write_text(self.PROVIDERS, encoding="utf-8")
        self.current = [f"old{n}.example" for n in range(1200)]
        disposable.TARGET.write_text("\n".join(self.current) + "\n", encoding="utf-8")

    def run_main(self, domains: list[str], *extra: str) -> tuple[int, str]:
        candidate = self.root / "candidate.txt"
        candidate.write_text("\r\n".join(domains) + "\r\n", encoding="utf-8")
        output = io.StringIO()
        with contextlib.redirect_stdout(output), contextlib.redirect_stderr(output):
            status = disposable.main([str(candidate), *extra])
        return status, output.getvalue()

    def test_lines_are_read_as_lower_case_distinct_domains(self) -> None:
        self.assertEqual(
            disposable.read_domains("# list\nA.Example\n\nb.example\na.example\n"),
            ["a.example", "b.example"],
        )
        for bad in ("not a domain", "http://x.example", "-x.example", "x..example", "localhost"):
            with self.subTest(bad=bad), self.assertRaises(disposable.ListError):
                disposable.read_domains(bad)

    def test_the_providers_are_read_from_the_shipped_plugin(self) -> None:
        source = (Path(__file__).resolve().parents[2] / "includes" / "users.php").read_text(encoding="utf-8")
        providers = disposable.read_providers(source)
        self.assertIn("gmail.com", providers)
        self.assertIn("outlook.com", providers)
        self.assertGreater(len(providers), 30)
        with self.assertRaises(disposable.ListError):
            disposable.read_providers("<?php // nothing here")

    def test_a_short_shrunken_or_provider_list_is_refused(self) -> None:
        providers = {"gmail.com"}
        with self.assertRaisesRegex(disposable.ListError, "at least 1000"):
            disposable.check(["a.example"] * 999, [], providers)
        with self.assertRaisesRegex(disposable.ListError, "shrank from 1200 to 1000"):
            disposable.check([f"n{n}.example" for n in range(1000)], self.current, providers)
        with self.assertRaisesRegex(disposable.ListError, "gmail.com"):
            disposable.check([*self.current, "gmail.com"], self.current, providers)
        disposable.check([*self.current, "new.example"], self.current, providers)

    def test_a_good_list_replaces_the_shipped_one_with_lf_endings_and_a_summary(self) -> None:
        candidate = [*self.current[1:], "new.example"]
        summary_file = self.root / "summary.md"
        status, output = self.run_main(candidate, "--write", "--summary", str(summary_file))

        self.assertEqual(status, 0, output)
        self.assertEqual(disposable.TARGET.read_bytes(), ("\n".join(candidate) + "\n").encode())
        written = summary_file.read_text(encoding="utf-8")
        self.assertIn("1200 domains: 1 added and 1 removed", written)
        self.assertIn("CC0", written)

    def test_a_refused_list_leaves_the_shipped_one_alone(self) -> None:
        before = disposable.TARGET.read_bytes()
        status, output = self.run_main([*self.current, "outlook.com"], "--write")

        self.assertEqual(status, 1)
        self.assertIn("::error::The disposable-domain list was refused", output)
        self.assertEqual(disposable.TARGET.read_bytes(), before)

    def test_the_summary_gives_the_totals_and_names_no_changed_domain(self) -> None:
        candidate = [*self.current[100:], *(f"new{n}.example" for n in range(300))]
        text = disposable.summary(candidate, self.current)
        self.assertIn("1400 domains: 300 added and 100 removed", text)
        self.assertNotIn(".example", text)


class SoftwareSupportTests(unittest.TestCase):
    """The monthly update of the shipped support dates."""

    def setUp(self) -> None:
        self.temporary = tempfile.TemporaryDirectory(prefix="es-optimizer-support-")
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        previous = Path.cwd()
        os.chdir(self.root)
        self.addCleanup(os.chdir, previous)
        (self.root / "includes" / "data").mkdir(parents=True)
        self.folder = self.root / "downloads"
        self.folder.mkdir()
        for product in support.PRODUCTS:
            self.download(product, [{"name": "2.0", "isEol": False, "eolFrom": "2030-01-31"}])

    def download(self, product: str, releases: list[dict[str, object]], **changes: object) -> None:
        data = {"schema_version": "1.2.1", "result": {"name": product, "releases": releases}, **changes}
        (self.folder / f"{product}.json").write_text(json.dumps(data), encoding="utf-8")

    def run_main(self, *extra: str) -> tuple[int, str]:
        output = io.StringIO()
        with contextlib.redirect_stdout(output), contextlib.redirect_stderr(output):
            status = support.main([str(self.folder), *extra])
        return status, output.getvalue()

    def test_every_product_of_the_plugin_is_downloaded(self) -> None:
        source = (Path(__file__).resolve().parents[2] / "includes" / "support.php").read_text(encoding="utf-8")
        for product in support.PRODUCTS:
            with self.subTest(product=product):
                self.assertIn(f"'{product}'", source)

    def test_the_shipped_list_has_every_product(self) -> None:
        shipped = json.loads((Path(__file__).resolve().parents[2] / support.TARGET).read_text(encoding="utf-8"))
        self.assertEqual(set(support.PRODUCTS), set(shipped["products"]))
        self.assertTrue(all(shipped["products"].values()))
        self.assertEqual(support.LICENSE, shipped["license"])
        self.assertEqual(4, len(shipped["license"]))

    def test_releases_keep_their_dates_and_names_that_are_not_numbers_are_skipped(self) -> None:
        releases = [
            {"name": "3.1", "isEol": False, "eoasFrom": "2029-01-01", "eolFrom": "2030-01-01", "eoesFrom": None},
            {"name": "3.0", "isEol": True},
            {"name": "rolling", "isEol": False},
        ]
        self.download("php", releases)
        found = support.read_product("php", (self.folder / "php.json").read_text(encoding="utf-8"))
        self.assertEqual(found, {"3.1": {"active": "2029-01-01", "end": "2030-01-01"}, "3.0": {"ended": True}})

    def test_another_format_product_or_value_is_refused(self) -> None:
        good: dict[str, object] = {"name": "2.0", "isEol": False}
        cases: dict[str, tuple[list[dict[str, object]], dict[str, object]]] = {
            "format": ([good], {"schema_version": "2.0.0"}),
            "product": ([good], {"result": {"name": "ruby", "releases": [good]}}),
            "no releases": ([], {}),
            "date": ([{**good, "eolFrom": "soon"}], {}),
            "flag": ([{**good, "isEol": "no"}], {}),
        }
        for name, (releases, changes) in cases.items():
            self.download("php", releases, **changes)
            with self.subTest(name=name):
                status, output = self.run_main("--write")
                self.assertEqual(status, 1)
                self.assertIn("::error::The support list was refused", output)
                self.assertFalse(support.TARGET.exists())

    def test_a_missing_file_is_refused(self) -> None:
        (self.folder / "redis.json").unlink()
        self.assertEqual(self.run_main("--write")[0], 1)
        self.assertFalse(support.TARGET.exists())

    def test_a_list_that_lost_releases_leaves_the_shipped_one_alone(self) -> None:
        self.download("php", [{"name": f"{n}.0", "isEol": False} for n in range(1, 11)])
        self.assertEqual(self.run_main("--write", "--date", "2027-01-01")[0], 0)
        before = support.TARGET.read_bytes()

        self.download("php", [{"name": f"{n}.0", "isEol": False} for n in range(1, 9)])
        status, output = self.run_main("--write")
        self.assertEqual(status, 1)
        self.assertIn("php keeps only 8 of its 10 releases", output)
        self.assertEqual(support.TARGET.read_bytes(), before)

    def test_the_summary_names_each_changed_release(self) -> None:
        self.assertEqual(self.run_main("--write", "--date", "2027-01-01")[0], 0)
        self.download("nginx", [{"name": "2.0", "isEol": False, "eolFrom": "2031-01-31"}])
        summary_file = self.root / "summary.md"
        status, output = self.run_main("--write", "--date", "2027-02-01", "--summary", str(summary_file))

        self.assertEqual(status, 0, output)
        written = summary_file.read_text(encoding="utf-8")
        self.assertIn("Changed: 1.", written)
        self.assertIn("- nginx 2.0: supported until 2031-01-31 (before: supported until 2030-01-31)", written)
        self.assertIn("MIT", written)
        shipped = json.loads(support.TARGET.read_text(encoding="utf-8"))
        self.assertEqual(shipped["checked"], "2027-02-01")
        self.assertEqual(shipped["products"]["nginx"], {"2.0": {"end": "2031-01-31"}})
        self.assertNotIn(b"\r", support.TARGET.read_bytes())

    def test_nothing_is_written_when_no_release_changed(self) -> None:
        self.assertEqual(self.run_main("--write", "--date", "2027-01-01")[0], 0)
        before = support.TARGET.read_bytes()
        self.assertEqual(self.run_main("--write", "--date", "2027-02-01")[0], 0)
        self.assertEqual(support.TARGET.read_bytes(), before)


if __name__ == "__main__":
    if os.environ.get("GITHUB_ACTIONS") != "true":
        raise SystemExit("Run these regression fixtures in GitHub Actions, not locally.")
    unittest.main(verbosity=2)
