#!/usr/bin/env python3
"""Build the list of support dates from downloaded endoflife.date files, and replace the shipped one with it."""

from __future__ import annotations

import argparse
import json
import re
import sys
import textwrap
from datetime import date
from pathlib import Path
from typing import TYPE_CHECKING

if TYPE_CHECKING:
    from collections.abc import Sequence

TARGET = Path("includes/data/software-support.json")
SOURCE_URL = "https://endoflife.date/"
# The products that includes/support.php can recognize, by their names at the source.
PRODUCTS = (
    "php",
    "mysql",
    "mariadb",
    "nginx",
    "apache-http-server",
    "redis",
    "valkey",
    "memcached",
    "ubuntu",
    "debian",
    "almalinux",
    "rocky-linux",
    "rhel",
    "centos",
    "centos-stream",
    "oracle-linux",
    "amazon-linux",
    "fedora",
    "opensuse",
    "alpine-linux",
)
# The source's license, whose notice goes with every copy of its data.
LICENSE = [
    " ".join(paragraph.split())
    for paragraph in textwrap.dedent(
        """\
        MIT License. Copyright 2020 endoflife.date contributors.

        Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated
        documentation files (the "Software"), to deal in the Software without restriction, including without limitation
        the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and
        to permit persons to whom the Software is furnished to do so, subject to the following conditions:

        The above copyright notice and this permission notice shall be included in all copies or substantial portions of
        the Software.

        THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO
        THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
        AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF
        CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER
        DEALINGS IN THE SOFTWARE.
        """
    ).split("\n\n")
]
SCHEMA = re.compile(r"^1\.")
VERSION = re.compile(r"^[0-9]{1,5}(?:\.[0-9]{1,5}){0,2}$")
# A new list may have at most this much fewer releases of a product than the shipped one.
MINIMUM_KEPT_SHARE = 0.9
# The dates of a release: the key in the shipped list, and the key at the source.
DATES = {"active": "eoasFrom", "end": "eolFrom", "paid": "eoesFrom"}

Release = dict[str, "str | bool"]
Products = dict[str, dict[str, Release]]


class ListError(Exception):
    """A list that must not be shipped."""


def read_date(value: object, where: str) -> str:
    """Read a date, or an empty string when there is none.

    Raises:
        ListError: When the value is neither a date nor missing.

    """
    if value is None:
        return ""
    try:
        return date.fromisoformat(str(value)).isoformat()
    except ValueError as error:
        msg = f"{where} is not a date: {str(value)[:40]!r}"
        raise ListError(msg) from error


def read_release(product: str, raw: dict[str, object]) -> Release:
    """Read when a release stops getting changes, fixes, and paid fixes.

    Raises:
        ListError: When a field is missing or has another type.

    """
    name = raw["name"]
    release: Release = {}
    for key, source_key in DATES.items():
        value = read_date(raw.get(source_key), f"{source_key} of {product} {name}")
        if value:
            release[key] = value
    ended = raw.get("isEol")
    if not isinstance(ended, bool):
        msg = f"isEol of {product} {name} is not a boolean"
        raise ListError(msg)
    # Some releases have ended on a date that nobody noted.
    if ended and "end" not in release:
        release["ended"] = True
    return release


def read_product(product: str, text: str) -> dict[str, Release]:
    """Read the releases of a product, newest first as at the source. Names that are not numbers are skipped.

    Raises:
        ListError: When the file is not the source's answer for this product.

    """
    try:
        data = json.loads(text)
        result = data["result"]
        releases = result["releases"]
        known = SCHEMA.match(data["schema_version"]) and result["name"] == product
    except (ValueError, KeyError, TypeError) as error:
        msg = f"the file for {product} cannot be read: {error!r}"
        raise ListError(msg) from error
    if not known or not isinstance(releases, list):
        msg = f"the file for {product} is of another product or format"
        raise ListError(msg)
    found = {
        str(raw["name"]): read_release(product, raw)
        for raw in releases
        if isinstance(raw, dict) and VERSION.match(str(raw.get("name", "")))
    }
    if not found:
        msg = f"the file for {product} has no releases"
        raise ListError(msg)
    return found


def check(candidate: Products, current: Products) -> None:
    """Refuse a list that lost many of a product's releases.

    Raises:
        ListError: When the list must not be shipped.

    """
    for product, releases in current.items():
        now = candidate.get(product, {})
        kept = len(releases.keys() & now.keys())
        if kept < len(releases) * MINIMUM_KEPT_SHARE:
            msg = f"{product} keeps only {kept} of its {len(releases)} releases"
            raise ListError(msg)


def describe(release: Release | None) -> str:
    """Write the dates of a release as text."""
    if release is None:
        return "not listed"
    names = {"active": "active until", "end": "supported until", "paid": "paid support until"}
    parts = [f"{names[key]} {release[key]}" for key in names if key in release]
    return ", ".join(["ended", *parts] if release.get("ended") else parts) or "no end date"


def summary(candidate: Products, current: Products) -> str:
    """Name each release that is new, gone, or has other dates, for the pull request."""
    lines: list[str] = []
    for product in sorted(candidate.keys() | current.keys()):
        now, before = candidate.get(product, {}), current.get(product, {})
        lines += [
            f"- {product} {name}: {describe(now.get(name))} (before: {describe(before.get(name))})"
            for name in [*now, *(name for name in before if name not in now)]
            if now.get(name) != before.get(name)
        ]
    count = sum(len(releases) for releases in candidate.values())
    return "\n".join(
        [
            f"The list has {count} releases of {len(candidate)} products. Changed: {len(lines)}.",
            "",
            *lines,
            "",
            f"Source: <{SOURCE_URL}>, MIT License.",
            "",
        ]
    )


def write(candidate: Products, checked: str) -> str:
    """Write the list as JSON with one release per line, so that a pull request shows what changed."""
    products = []
    for product, releases in candidate.items():
        rows = ",\n".join(f"\t\t\t{json.dumps(name)}: {json.dumps(release)}" for name, release in releases.items())
        products.append(f"\t\t{json.dumps(product)}: {{\n{rows}\n\t\t}}")
    notice = ",\n".join(f"\t\t{json.dumps(paragraph)}" for paragraph in LICENSE)
    head = (
        f'\t"source": {json.dumps(SOURCE_URL)},\n\t"license": [\n{notice}\n\t],\n\t"checked": {json.dumps(checked)},\n'
    )
    return "{\n" + head + '\t"products": {\n' + ",\n".join(products) + "\n\t}\n}\n"


def main(argv: Sequence[str] | None = None) -> int:
    """Check the downloaded files, and write the list and a summary when asked."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("folder", nargs="?", type=Path, help="folder with one <product>.json per product")
    parser.add_argument("--products", action="store_true", help="print the names of the products to download")
    parser.add_argument("--date", type=date.fromisoformat, default=None, help="date of the download (default: today)")
    parser.add_argument("--write", action="store_true", help=f"replace {TARGET} with the list")
    parser.add_argument("--summary", type=Path, help="file to write the pull request summary to")
    args = parser.parse_args(argv)

    if args.products:
        print("\n".join(PRODUCTS))
        return 0
    if args.folder is None:
        parser.error("name the folder with the downloaded files")

    try:
        candidate = {
            product: read_product(product, (args.folder / f"{product}.json").read_text(encoding="utf-8"))
            for product in PRODUCTS
        }
        current = json.loads(TARGET.read_text(encoding="utf-8"))["products"] if TARGET.exists() else {}
        check(candidate, current)
    except (ListError, OSError, ValueError, KeyError) as error:
        print(f"::error::The support list was refused: {error}", file=sys.stderr)
        return 1

    text = summary(candidate, current)
    # The date alone is no reason for a pull request.
    if args.write and candidate != current:
        checked = (args.date or date.today()).isoformat()  # noqa: DTZ011 - The day is enough.
        TARGET.write_text(write(candidate, checked), encoding="utf-8", newline="\n")
    if args.summary:
        args.summary.write_text(text, encoding="utf-8")
    print(text)
    return 0


if __name__ == "__main__":
    sys.exit(main())
