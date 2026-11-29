#!/usr/bin/env bash

# Deprecated: use "php blast.php" instead.
# This wrapper is retained temporarily for backward compatibility.

set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

# Composer installs seablast/seablast in vendor/seablast/seablast.
VENDOR_DIR="$SCRIPT_DIR/vendor/seablast/seablast"

# Also support the shorter vendor/seablast directory layout.
if [[ ! -f "$VENDOR_DIR/blast.php" && -f "$SCRIPT_DIR/vendor/seablast/blast.php" ]]; then
    VENDOR_DIR="$SCRIPT_DIR/vendor/seablast"
fi

# Update blast.php if the vendor version exists and differs.
if [[ -f "$VENDOR_DIR/blast.php" ]] && ! cmp -s "$VENDOR_DIR/blast.php" "$SCRIPT_DIR/blast.php"; then
    cp "$VENDOR_DIR/blast.php" "$SCRIPT_DIR/blast.php"
    printf 'Updated blast.php from %s\n' "$VENDOR_DIR" >&2
fi

# Copy the default configuration only if it does not already exist.
if [[ -f "$VENDOR_DIR/conf/blast.conf.php" && ! -e "$SCRIPT_DIR/conf/blast.conf.php" ]]; then
    mkdir -p "$SCRIPT_DIR/conf"
    cp "$VENDOR_DIR/conf/blast.conf.php" "$SCRIPT_DIR/conf/blast.conf.php"
    printf 'Created conf/blast.conf.php (review and customize it).\n' >&2
fi

# Ensure that blast.php is available.
if [[ ! -f "$SCRIPT_DIR/blast.php" ]]; then
    printf 'Error: blast.php not found. Install/update Seablast first.\n' >&2
    exit 1
fi

# Inform the user about deprecation.
printf 'DEPRECATED: blast.sh will be removed in a future release. Use "php blast.php" instead.\n' >&2

# Forward all arguments and preserve the PHP process exit code.
exec php "$SCRIPT_DIR/blast.php" "$@"
