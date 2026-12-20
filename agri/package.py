"""Builds the downloadable AgriSoil package: a zip a farmer can unpack and start.

The zip holds the app, the launchers, the manual and sample files. It leaves out
tests, manual sources and anything personal (the farm database, the trained model,
sensor logs), so a package built from a running copy never carries someone's records.
"""

from __future__ import annotations

import io
import zipfile
from pathlib import Path

from agri import __version__

ROOT = Path(__file__).resolve().parent.parent

# Files and folders that go into the package, relative to the project root.
INCLUDE = [
    "app.py",
    "agri",
    ".streamlit/config.toml",
    "requirements.txt",
    "README.md",
    "LICENSE",
    "INSTALL.txt",
    "start_agrisoil.bat",
    "start_agrisoil.sh",
    "start_agrisoil.command",
    "tools/sensor_logger.py",
    "docs/manual/AgriSoil_User_Manual.pdf",
    "docs/manual/AgriSoil_User_Manual.epub",
    "docs/manual/sample_lab_results.xlsx",
    "docs/sample_reports",
]

SKIP_SUFFIXES = {".pyc", ".pyo", ".db", ".joblib", ".log"}
SKIP_DIRS = {"__pycache__", ".pytest_cache", ".venv"}
EXECUTABLE = {"start_agrisoil.sh", "start_agrisoil.command"}


def package_name() -> str:
    return f"AgriSoil-{__version__}"


def package_files(root: Path = ROOT) -> list[Path]:
    """Every file that goes into the zip, as paths relative to root."""
    files: list[Path] = []
    for entry in INCLUDE:
        path = root / entry
        if path.is_file():
            files.append(Path(entry))
        elif path.is_dir():
            for f in sorted(path.rglob("*")):
                rel = f.relative_to(root)
                if f.is_file() and f.suffix not in SKIP_SUFFIXES and not SKIP_DIRS & set(rel.parts):
                    files.append(rel)
    return files


def build_zip(root: Path = ROOT) -> bytes:
    """The package as zip bytes, with everything under one AgriSoil-x.y.z folder."""
    top = package_name()
    buf = io.BytesIO()
    with zipfile.ZipFile(buf, "w", zipfile.ZIP_DEFLATED, compresslevel=6) as zf:
        for rel in package_files(root):
            info = zipfile.ZipInfo(f"{top}/{rel.as_posix()}", date_time=(2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            mode = 0o755 if rel.name in EXECUTABLE else 0o644
            info.external_attr = (0o100000 | mode) << 16
            zf.writestr(info, (root / rel).read_bytes())
        # An empty data folder, where the app keeps the farm database.
        data_dir = zipfile.ZipInfo(f"{top}/data/")
        data_dir.external_attr = (0o040755 << 16) | 0x10
        zf.writestr(data_dir, b"")
    return buf.getvalue()


def write_zip(dest_dir: Path) -> Path:
    dest_dir.mkdir(parents=True, exist_ok=True)
    out = dest_dir / f"{package_name()}.zip"
    out.write_bytes(build_zip())
    return out
