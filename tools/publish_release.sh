#!/usr/bin/env bash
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

set -euo pipefail
: "${GH_REPO:?}" "${GITHUB_SHA:?}" "${RELEASE_TAG:?}"

# The builder validated the tag. A hyphen in build metadata has no bearing on precedence.
prerelease=false
if [[ "${RELEASE_TAG%%+*}" == *-* ]]; then prerelease=true; fi

python3 - <<'PY'
import os, pathlib
version = os.environ['RELEASE_TAG'][1:]
text = pathlib.Path('CHANGELOG.md').read_text()
section = text.split('## ' + version + ' - ', 1)[1]
notes = section.split('\n', 1)[1].split('\n## ', 1)[0].strip()
pathlib.Path('release-notes.txt').write_text(notes + '\n')
PY

# A failed tag lookup cannot distinguish a missing release from an outage.
# The release list includes drafts for the workflow's write token.
gh api "repos/$GH_REPO/releases?per_page=100" --paginate --slurp > release-state.json
release_state=$(python3 - <<'PYTHON'
import json, os
with open("release-state.json") as state:
    pages = json.load(state)
if not isinstance(pages, list) or not pages or not all(isinstance(page, list) for page in pages):
    raise SystemExit("Invalid release list")
matches = []
for page in pages:
    for item in page:
        if (not isinstance(item, dict) or not isinstance(item.get("tag_name"), str)
                or not item["tag_name"] or not isinstance(item.get("draft"), bool)):
            raise SystemExit("Invalid release record")
        if item["tag_name"] == os.environ["RELEASE_TAG"]:
            matches.append(item)
if any(item["draft"] is not True for item in matches):
    raise SystemExit("Refusing to replace a published release")
if len(matches) > 1:
    raise SystemExit("Multiple drafts for the release tag")
print("draft" if matches else "new")
PYTHON
)
if [[ "$release_state" == draft ]]; then
  gh release upload "$RELEASE_TAG" dist/* --clobber
else
  gh release create "$RELEASE_TAG" dist/* --verify-tag --draft \
    --title "Doctor $RELEASE_TAG" --notes-file release-notes.txt --prerelease="$prerelease"
fi
gh release edit "$RELEASE_TAG" --notes-file release-notes.txt \
  --target "$GITHUB_SHA" --prerelease="$prerelease" --draft=false
