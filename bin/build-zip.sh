#!/usr/bin/env bash
# プラグイン配布用 zip を作成するスクリプト
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PLUGIN_FOLDER="$(basename "$PLUGIN_DIR")"
PARENT_DIR="$(dirname "$PLUGIN_DIR")"
DIST_FILE="${PLUGIN_DIR}/${PLUGIN_FOLDER}.zip"

echo "Building zip: ${DIST_FILE}"

# 古い zip を削除
rm -f "$DIST_FILE"

# 親ディレクトリから zip を作成（フォルダ構造を保持）
cd "$PARENT_DIR"
zip -r "$DIST_FILE" "$PLUGIN_FOLDER/" \
  --exclude "$PLUGIN_FOLDER/node_modules/*" \
  --exclude "$PLUGIN_FOLDER/src/*" \
  --exclude "$PLUGIN_FOLDER/bin/*" \
  --exclude "$PLUGIN_FOLDER/package.json" \
  --exclude "$PLUGIN_FOLDER/package-lock.json" \
  --exclude "$PLUGIN_FOLDER/.gitignore" \
  --exclude "$PLUGIN_FOLDER/*.zip" \
  --exclude "*/.DS_Store"

echo "Done: ${DIST_FILE}"
