#!/usr/bin/env bash
# Builds the source of the GitHub Pages site of the decrees and responsa ad dubia in OUTPUT_DIR: the pages
# `python3 -m notitiae.wiki` renders from the register, the home page again as index.md, and the Jekyll configuration.
# The deploy workflow (.github/workflows/decrees-pages.yml) runs it, then builds the site with Jekyll.
set -euo pipefail

out="${1:?usage: build.sh OUTPUT_DIR}"
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
scripts="$(cd "${here}/../.." && pwd)"

(cd "${scripts}" && python3 -m notitiae.wiki > /dev/null)

mkdir -p "${out}"
for page in "${scripts}"/notitiae/out/wiki/Decrees-and-responsa*.md; do
    # The markdownlint directive opens each page: without it the page's first heading gives its title
    sed '1{/^<!-- markdownlint-disable .*-->$/d}' "${page}" > "${out}/$(basename "${page}")"
done
cp "${here}/_config.yml" "${out}/_config.yml"
cp -r "${here}/_layouts" "${out}/"
cp "${out}/Decrees-and-responsa.md" "${out}/index.md"
echo "Built the site source in ${out}: $(find "${out}" -name '*.md' | wc -l) pages."
