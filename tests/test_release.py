# SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
#
# This file is part of plugin_doctor, a plugin for Cacti.
# https://github.com/somethingwithproof/plugin_doctor
#
# This program is free software; you can redistribute it and/or modify it
# under the terms of the GNU General Public License as published by the Free
# Software Foundation; either version 2 of the License, or (at your option)
# any later version.
#
# This program is distributed in the hope that it will be useful, but WITHOUT
# ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
# FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
# more details.

"""Release-contract checks; no network access or third-party dependencies."""

import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest
from unittest.mock import patch
import zipfile

spec = importlib.util.spec_from_file_location("build_release", Path(__file__).parents[1] / "tools/build_release.py")
release = importlib.util.module_from_spec(spec)
spec.loader.exec_module(release)


class ReleaseTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name) / "source"
        self.root.mkdir()
        self.out = Path(self.temp.name) / "dist"
        for name in release.ROOT_FILES | {"cli/doctor.php", "scripts/ss_doctor_stats.php", "images/logo.png", "schema/doctor.schema.yaml", "locales/po/cacti.pot", "locales/po/de-DE.po",
                                          "locales/LC_MESSAGES/de-DE.mo", "locales/build_gettext.sh", "docs/i18n/es-419/README.md", "vendor/private", ".env"}:
            path = self.root / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text("fixture\n")
        (self.root / "INFO").write_text("[info]\nname = doctor\nversion = 0.5.1\n")
        (self.root / "CHANGELOG.md").write_text("## 0.5.1 - 2026-11-08\n\n- Fixes.\n")
        subprocess.check_call(["git", "-C", str(self.root), "init", "-q"])
        self.commit(*sorted(release.ROOT_FILES), "cli", "scripts", "images", "schema", "locales", "docs", "vendor", ".env")

    def test_semver(self):
        for tag in ["v1.0.0", "v0.5.1-rc.1", "v1.2.3+build.01"]:
            self.assertEqual(release.version_from_tag(tag), tag[1:])
        for tag in ["1.0.0", "v01.2.3", "v1.2", "v1.2.3-01", "v1.2.3-", "v1.2.3/a"]:
            with self.subTest(tag=tag), self.assertRaises(ValueError):
                release.version_from_tag(tag)

    def test_failed_release_lookup_stops_before_publication(self) -> None:
        script = Path(__file__).resolve().parents[1] / "tools/publish_release.sh"
        (self.root / "python3").symlink_to(sys.executable)
        gh = self.root / "gh"
        gh.write_text("""#!/bin/sh
echo "$@" >> calls
if [ "$1" = api ] || [ "$2" = view ]; then
    echo '[[]]'
    echo 'HTTP 503' >&2
    exit 1
fi
""")
        gh.chmod(0o700)
        result = subprocess.run(
            ["/bin/bash", str(script)], cwd=self.root,
            capture_output=True, text=True,
            env={"PATH": str(self.root), "RELEASE_TAG": "v0.5.1",
                 "GITHUB_SHA": "a" * 40, "GH_REPO": "example/fixture"},
        )
        self.assertIn("HTTP 503", result.stderr)
        calls = (self.root / "calls").read_text().splitlines()
        self.assertEqual(len(calls), 1, calls)
        self.assertNotEqual(result.returncode, 0)

    def test_publication_distinguishes_prereleases_from_build_metadata(self) -> None:
        script = Path(__file__).resolve().parents[1] / "tools/publish_release.sh"
        # Only the fixture CLI is available. No GitHub request or token is needed.
        (self.root / "python3").symlink_to(sys.executable)
        gh = self.root / "gh"
        gh.write_text("""#!/bin/sh
echo "$@" >> calls
if [ "$1" = api ]; then
    echo "$RELEASES"
elif [ "$2" = upload ] && [ "$MODE" = failed-upload ]; then
    exit 9
fi
""")
        gh.chmod(0o700)
        (self.root / "dist").mkdir()
        (self.root / "dist/SHA256SUMS").touch()
        for tag, prerelease in [("v1.0.0", "false"), ("v1.0.0+build-1", "false"),
                                ("v1.0.0-rc.1+build-1", "true")]:
            (self.root / "CHANGELOG.md").write_text(f"## {tag[1:]} - 2026-12-15\n\n- Fixes.\n")
            for mode, expected in [("new", ["create", "edit"]),
                                   ("draft", ["upload", "edit"]),
                                   ("failed-upload", ["upload"]),
                                   ("published", []),
                                   ("duplicate", []),
                                   ("invalid", []),
                                   ("empty", ["create", "edit"])]:
                with self.subTest(tag=tag, mode=mode):
                    pages = [[{"tag_name": "v0.9.0", "draft": False}]]
                    if mode == "empty":
                        pages = [[]]
                    elif mode == "invalid":
                        pages.append([{"tag_name": None, "draft": True}])
                    elif mode == "duplicate":
                        pages.extend([[{"tag_name": tag, "draft": True}]] * 2)
                    elif mode != "new":
                        pages.append([{"tag_name": tag,
                                       "draft": mode != "published"}])
                    calls = self.root / "calls"
                    calls.write_text("")
                    result = subprocess.run(
                        ["/bin/bash", str(script)], cwd=self.root, capture_output=True, text=True,
                        env={"PATH": str(self.root), "MODE": mode, "RELEASE_TAG": tag,
                             "RELEASES": json.dumps(pages),
                             "GITHUB_SHA": "a" * 40, "GH_REPO": "example/fixture"},
                    )
                    if mode == "failed-upload":
                        self.assertEqual(result.returncode, 9)
                    elif mode in {"invalid", "duplicate"}:
                        self.assertNotEqual(result.returncode, 0)
                        self.assertIn("Invalid release" if mode == "invalid" else "Multiple drafts", result.stderr)
                    elif mode == "published":
                        self.assertNotEqual(result.returncode, 0)
                        self.assertIn("Refusing to replace a published release", result.stderr)
                    else:
                        self.assertEqual(result.returncode, 0, result.stderr)
                    lookup, *commands = [
                        line.split() for line in calls.read_text().splitlines()
                    ]
                    self.assertEqual(lookup[0], "api")
                    self.assertIn("repos/example/fixture/releases?per_page=100",
                                  lookup)
                    self.assertIn("--paginate", lookup)
                    self.assertIn("--slurp", lookup)
                    self.assertEqual([cmd[1] for cmd in commands], expected)
                    for cmd in commands:
                        if cmd[1] == "create":
                            self.assertIn("--verify-tag", cmd)
                            self.assertIn("--draft", cmd)
                        if cmd[1] in {"create", "edit"}:
                            self.assertIn("--prerelease=" + prerelease, cmd)

    def test_version_mismatch_creates_nothing(self):
        with self.assertRaises(ValueError):
            release.build(self.root, "v0.5.2", self.out)
        self.assertFalse(self.out.exists())

    def commit(self, *paths):
        subprocess.check_call(["git", "-C", str(self.root), "add", "-f", "--", *paths])
        subprocess.check_call(["git", "-C", str(self.root),
                               "-c", "user.name=Release Fixture", "-c", "user.email=fixture@example.invalid",
                               "-c", "commit.gpgsign=false", "commit", "-qm", "fixture update"])

    def test_repository_reads_reject_unapproved_operations_before_execution(self):
        with patch.object(release.subprocess, "check_output") as execute:
            for operation, revision, paths in [
                ("commit", None, ()), ("info", "HEAD", ()),
                ("archive", "a" * 40, ("../outside",)),
                ("archive", "a" * 40, ("-option",)),
                ("archive", "a" * 40, ("cli/*.php",)),
                ("info", "a" * 40, ("README.md",)),
            ]:
                with self.subTest(operation=operation, paths=paths), self.assertRaises(ValueError):
                    release.git_read(self.root, operation, revision, paths)
            execute.assert_not_called()

    def test_missing_release_notes_are_rejected(self):
        (self.root / "CHANGELOG.md").write_text("## Unreleased\n")
        self.commit("CHANGELOG.md")
        with self.assertRaises(ValueError):
            release.build(self.root, "v0.5.1", self.out)

    def test_export_attributes_cannot_hide_runtime_files(self):
        (self.root / ".gitattributes").write_text("doctor.php export-ignore\n")
        self.commit(".gitattributes")
        with self.assertRaises(ValueError):
            release.build(self.root, "v0.5.1", self.out)

    def test_missing_compiled_catalogs_are_rejected(self):
        subprocess.check_call(["git", "-C", str(self.root), "rm", "-q", "--", "locales/LC_MESSAGES/de-DE.mo"])
        subprocess.check_call(["git", "-C", str(self.root), "-c", "user.name=Release Fixture",
                               "-c", "user.email=fixture@example.invalid", "-c", "commit.gpgsign=false",
                               "commit", "-qm", "drop catalog"])
        with self.assertRaises(ValueError):
            release.build(self.root, "v0.5.1", self.out)
        self.assertFalse(self.out.exists())

    def test_symlinks_are_not_packaged(self):
        (self.root / "images/link").symlink_to("../.env")
        self.commit("images/link")
        with self.assertRaises(ValueError):
            release.build(self.root, "v0.5.1", self.out)

    def test_archives_use_committed_runtime_files_and_checksums(self):
        (self.root / "doctor.php").write_text("uncommitted edit")
        release.build(self.root, "v0.5.1", self.out)
        with tarfile.open(self.out / "doctor-0.5.1.tar.gz") as tar, \
                zipfile.ZipFile(self.out / "doctor-0.5.1.zip") as zipped:
            self.assertEqual(sorted(tar.getnames()), sorted(zipped.namelist()))
            self.assertIn("doctor/cli/doctor.php", tar.getnames())
            self.assertIn("doctor/scripts/ss_doctor_stats.php", tar.getnames())
            self.assertIn("doctor/doctor_dependencies.php", tar.getnames())
            self.assertIn("doctor/schema/doctor.schema.yaml", tar.getnames())
            self.assertIn("doctor/locales/po/de-DE.po", tar.getnames())
            self.assertIn("doctor/locales/LC_MESSAGES/de-DE.mo", tar.getnames())
            self.assertIn("doctor/docs/i18n/es-419/README.md", tar.getnames())
            self.assertNotIn("doctor/locales/build_gettext.sh", tar.getnames())
            self.assertNotIn("doctor/.env", tar.getnames())
            self.assertNotIn("doctor/vendor/private", tar.getnames())
            self.assertEqual(tar.extractfile("doctor/doctor.php").read(), b"fixture\n")
            for member in tar:
                self.assertTrue(member.isfile())
                self.assertEqual(tar.extractfile(member).read(), zipped.read(member.name))
        manifest = json.loads((self.out / "release.json").read_text())
        self.assertEqual(manifest["commit"], release.git_read(self.root, "head").decode().strip())
        for line in (self.out / "SHA256SUMS").read_text().splitlines():
            digest, name = line.split("  ")
            self.assertEqual(digest, hashlib.sha256((self.out / name).read_bytes()).hexdigest())
        second = self.out.with_name("second")
        release.build(self.root, "v0.5.1", second)
        for path in self.out.iterdir():
            self.assertEqual(path.read_bytes(), (second / path.name).read_bytes())
        with self.assertRaises(FileExistsError):
            release.build(self.root, "v0.5.1", self.out)


if __name__ == "__main__":
    unittest.main()
