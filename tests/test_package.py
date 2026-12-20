import io
import zipfile

from agri import __version__, package


def test_package_zip_contents(tmp_path):
    data = package.build_zip()
    zf = zipfile.ZipFile(io.BytesIO(data))
    names = zf.namelist()
    top = f"AgriSoil-{__version__}/"
    assert all(n.startswith(top) for n in names)
    for needed in ["app.py", "agri/soil.py", "agri/package.py", "requirements.txt", "INSTALL.txt",
                   "start_agrisoil.bat", "start_agrisoil.sh", "start_agrisoil.command",
                   ".streamlit/config.toml", "docs/manual/AgriSoil_User_Manual.pdf", "data/"]:
        assert top + needed in names, needed
    # Nothing personal or build-only.
    assert not any(n.endswith((".db", ".joblib", ".pyc")) for n in names)
    assert not any("/tests/" in n or "__pycache__" in n or "/.venv/" in n for n in names)
    # Unix start files keep their executable bit.
    mode = zf.getinfo(top + "start_agrisoil.sh").external_attr >> 16
    assert mode & 0o111
    assert zf.testzip() is None


def test_package_skips_farm_database(tmp_path):
    (tmp_path / "agri").mkdir()
    (tmp_path / "agri" / "soil.py").write_text("x = 1\n")
    (tmp_path / "agri" / "stray.db").write_text("records")
    (tmp_path / "agri" / "__pycache__").mkdir()
    (tmp_path / "agri" / "__pycache__" / "soil.cpython.pyc").write_bytes(b"\0")
    files = {p.as_posix() for p in package.package_files(tmp_path)}
    assert files == {"agri/soil.py"}


def test_windows_launcher_uses_crlf():
    raw = (package.ROOT / "start_agrisoil.bat").read_bytes()
    assert b"\r\n" in raw and b"\n" not in raw.replace(b"\r\n", b"")
