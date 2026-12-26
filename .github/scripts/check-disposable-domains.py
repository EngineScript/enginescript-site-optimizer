#!/usr/bin/env python3
"""Check a downloaded disposable-domain list, and replace the shipped one with it."""

from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path
from typing import TYPE_CHECKING

if TYPE_CHECKING:
    from collections.abc import Sequence

TARGET = Path("includes/data/disposable-domains.txt")
PROVIDERS_SOURCE = Path("includes/users.php")
SOURCE_URL = (
    "https://github.com/disposable-email-domains/disposable-email-domains/blob/main/disposable_email_blocklist.conf"
)
# A list this short is a failed or truncated download, not an update.
MINIMUM_DOMAINS = 1000
# A new list may be at most this much shorter than the shipped one.
MINIMUM_KEPT_SHARE = 0.9
# Domains named in the pull request for each of "added" and "removed".
SHOWN_DOMAINS = 50
DOMAIN_PATTERN = re.compile(r"^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$")
PROVIDERS_FUNCTION = re.compile(
    r"function es_optimizer_users_common_providers\(\): array \{\s*return \[(?P<body>.*?)\];",
    re.DOTALL,
)
QUOTED = re.compile(r"'([^']+)'")


class ListError(Exception):
    """A list that must not be shipped."""


def read_domains(text: str) -> list[str]:
    """Read one domain per line; blank lines and "#" comments are skipped.

    Raises:
        ListError: When a line is not a domain name.

    """
    domains: list[str] = []
    for number, raw in enumerate(text.splitlines(), start=1):
        line = raw.strip().lower()
        if not line or line.startswith("#"):
            continue
        if not DOMAIN_PATTERN.match(line):
            msg = f"line {number} is not a domain name: {raw[:80]!r}"
            raise ListError(msg)
        domains.append(line)
    return list(dict.fromkeys(domains))


def read_providers(source: str) -> set[str]:
    """Read the common providers from es_optimizer_users_common_providers().

    Raises:
        ListError: When the function or its list cannot be found.

    """
    match = PROVIDERS_FUNCTION.search(source)
    providers = set(QUOTED.findall(match.group("body"))) if match else set()
    if not providers:
        msg = f"the common providers could not be read from {PROVIDERS_SOURCE}"
        raise ListError(msg)
    return providers


def covered(providers: set[str]) -> set[str]:
    """Name each provider and every domain it belongs to, since the plugin also matches parent domains."""
    names: set[str] = set()
    for provider in providers:
        labels = provider.split(".")
        names.update(".".join(labels[start:]) for start in range(len(labels)))
    return names


def check(candidate: list[str], current: list[str], providers: set[str]) -> None:
    """Refuse a list that is too short, shrank too much, or names a common provider or a domain it belongs to.

    Raises:
        ListError: When the list must not be shipped.

    """
    if len(candidate) < MINIMUM_DOMAINS:
        msg = f"the list has {len(candidate)} domains; at least {MINIMUM_DOMAINS} are expected"
        raise ListError(msg)
    if current and len(candidate) < len(current) * MINIMUM_KEPT_SHARE:
        msg = f"the list shrank from {len(current)} to {len(candidate)} domains"
        raise ListError(msg)
    listed = sorted(set(candidate) & covered(providers))
    if listed:
        msg = "the list names common mail providers, or domains they belong to: " + ", ".join(listed)
        raise ListError(msg)


def summary(candidate: list[str], current: list[str]) -> str:
    """Describe the change for the pull request."""
    added = sorted(set(candidate) - set(current))
    removed = sorted(set(current) - set(candidate))
    refused = (
        f"The check refused any line that is not a domain name, a list under {MINIMUM_DOMAINS} domains "
        f"or more than {round((1 - MINIMUM_KEPT_SHARE) * 100)}% shorter than the shipped one, and any "
        "common mail provider from `es_optimizer_users_common_providers()` or domain one belongs to, such as `co.uk`."
    )
    lines = [
        f"The list now has {len(candidate)} domains: {len(added)} added and {len(removed)} removed.",
        "",
        f"Source: <{SOURCE_URL}>, dedicated to the public domain (CC0 1.0).",
        "",
        refused,
    ]
    for title, domains in (("Added", added), ("Removed", removed)):
        if domains:
            shown = ", ".join(f"`{domain}`" for domain in domains[:SHOWN_DOMAINS])
            extra = len(domains) - SHOWN_DOMAINS
            more = f" and {extra} more" if extra > 0 else ""
            lines += ["", f"**{title}:** {shown}{more}"]
    return "\n".join(lines) + "\n"


def main(argv: Sequence[str] | None = None) -> int:
    """Check the candidate list, and write it and a summary when asked."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("candidate", type=Path, help="downloaded list")
    parser.add_argument("--write", action="store_true", help=f"replace {TARGET} with the list")
    parser.add_argument("--summary", type=Path, help="file to write the pull request summary to")
    args = parser.parse_args(argv)

    try:
        candidate = read_domains(args.candidate.read_text(encoding="utf-8"))
        current = read_domains(TARGET.read_text(encoding="utf-8")) if TARGET.exists() else []
        check(candidate, current, read_providers(PROVIDERS_SOURCE.read_text(encoding="utf-8")))
    except (ListError, OSError, UnicodeDecodeError) as error:
        print(f"::error::The disposable-domain list was refused: {error}", file=sys.stderr)
        return 1

    if args.write:
        TARGET.write_text("\n".join(candidate) + "\n", encoding="utf-8", newline="\n")
    if args.summary:
        args.summary.write_text(summary(candidate, current), encoding="utf-8")
    print(summary(candidate, current))
    return 0


if __name__ == "__main__":
    sys.exit(main())
