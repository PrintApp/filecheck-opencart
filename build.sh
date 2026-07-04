#!/bin/bash
# Build OpenCart 3 and OpenCart 4 extension packages as installable .ocmod.zip files.
set -euo pipefail

ROOT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
DIST_DIR="${ROOT_DIR}/dist"

rm -rf "${DIST_DIR}"
mkdir -p "${DIST_DIR}"

echo "=========================================================="
echo "📦 Packaging Filecheck OpenCart Extensions..."
echo "=========================================================="

create_zip() {
    local source_dir="$1"
    local output_file="$2"
    local -a entries=("${@:3}")

    python3 - "$source_dir" "$output_file" "${entries[@]}" <<'PY'
import os
import sys
import zipfile

source_dir = sys.argv[1]
output_file = sys.argv[2]
entries = sys.argv[3:]

with zipfile.ZipFile(output_file, 'w', compression=zipfile.ZIP_DEFLATED) as zf:
    for entry in entries:
        full_path = os.path.join(source_dir, entry)
        if not os.path.exists(full_path):
            raise FileNotFoundError(f"Missing package entry: {entry}")

        if os.path.isdir(full_path):
            zf.writestr(entry.rstrip('/') + '/', b'')
            for dirpath, dirnames, filenames in os.walk(full_path):
                dirnames.sort()
                filenames.sort()
                for dirname in dirnames:
                    folder_path = os.path.join(dirpath, dirname)
                    rel_path = os.path.relpath(folder_path, source_dir)
                    zf.writestr(rel_path.rstrip('/') + '/', b'')
                for filename in filenames:
                    file_path = os.path.join(dirpath, filename)
                    rel_path = os.path.relpath(file_path, source_dir)
                    zf.write(file_path, rel_path)
        else:
            zf.write(full_path, entry)
PY
}

if [ -d "${ROOT_DIR}/oc3" ]; then
    echo "⚡ Packaging OpenCart 3..."
    create_zip "${ROOT_DIR}/oc3" "${DIST_DIR}/filecheck-oc3.ocmod.zip" upload install.xml
    echo "✅ Success: dist/filecheck-oc3.ocmod.zip created."
fi

if [ -d "${ROOT_DIR}/oc4" ]; then
    echo "⚡ Packaging OpenCart 4..."
    create_zip "${ROOT_DIR}/oc4" "${DIST_DIR}/filecheck-oc4.ocmod.zip" admin catalog system install.json install.xml
    echo "✅ Success: dist/filecheck-oc4.ocmod.zip created."
fi

echo "=========================================================="
echo "🎉 Build complete! Check the 'dist/' folder for your release zips."
echo "=========================================================="
