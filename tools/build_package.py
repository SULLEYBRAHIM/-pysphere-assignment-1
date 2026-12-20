"""Builds dist/AgriSoil-<version>.zip, the package people download and unpack.

    python tools/build_package.py
"""

from __future__ import annotations

import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))

from agri import package  # noqa: E402


def main() -> None:
    out = package.write_zip(ROOT / "dist")
    files = package.package_files()
    print(f"Wrote {out.relative_to(ROOT)}: {len(files)} files, {out.stat().st_size / 1e6:.1f} MB")


if __name__ == "__main__":
    main()
