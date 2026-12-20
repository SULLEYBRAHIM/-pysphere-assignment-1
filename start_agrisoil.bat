@echo off
rem Starts AgriSoil on Windows. The first run sets up a private
rem Python environment in .venv (needs internet, takes a few minutes).
setlocal
cd /d "%~dp0"

set "PY="
py -3 -c "import sys; sys.exit(0 if sys.version_info >= (3, 10) else 1)" >nul 2>nul
if not errorlevel 1 set "PY=py -3"
if not defined PY (
    python -c "import sys; sys.exit(0 if sys.version_info >= (3, 10) else 1)" >nul 2>nul
    if not errorlevel 1 set "PY=python"
)
if not defined PY (
    echo AgriSoil needs Python 3.10 or newer.
    echo Install it from https://www.python.org/downloads/
    echo and tick "Add python.exe to PATH" in the installer, then run this file again.
    goto fail
)

if not exist ".venv\Scripts\python.exe" (
    echo First start: setting up AgriSoil. This takes a few minutes and needs internet.
    %PY% -m venv .venv
    if errorlevel 1 (
        echo Could not create the Python environment.
        goto fail
    )
)

if not exist ".venv\installed.txt" (
    ".venv\Scripts\python.exe" -m pip install --upgrade pip --disable-pip-version-check -q
    ".venv\Scripts\python.exe" -m pip install -r requirements.txt --disable-pip-version-check
    if errorlevel 1 (
        echo Installing the libraries failed. Check the internet connection and run this file again.
        goto fail
    )
    echo installed> ".venv\installed.txt"
)

echo Starting AgriSoil at http://localhost:8501  (close this window to stop it)
".venv\Scripts\python.exe" -m streamlit run app.py
goto end

:fail
echo.
pause
exit /b 1

:end
pause
