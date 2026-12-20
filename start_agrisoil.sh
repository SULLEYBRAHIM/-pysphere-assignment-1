#!/usr/bin/env bash
# Starts AgriSoil on macOS or Linux. The first run sets up a private
# Python environment in .venv (needs internet, takes a few minutes).
cd "$(dirname "$0")" || exit 1

pause_exit() { echo; read -r -p "Press Enter to close." _; exit 1; }

PY=""
for c in python3 python; do
  if command -v "$c" >/dev/null 2>&1 && "$c" -c 'import sys; sys.exit(0 if sys.version_info >= (3, 10) else 1)' 2>/dev/null; then
    PY="$c"; break
  fi
done
if [ -z "$PY" ]; then
  echo "AgriSoil needs Python 3.10 or newer."
  echo "Install it from https://www.python.org/downloads/ and run this file again."
  pause_exit
fi

if [ ! -x .venv/bin/python ]; then
  echo "First start: setting up AgriSoil. This takes a few minutes and needs internet."
  if ! "$PY" -m venv .venv; then
    rm -rf .venv
    echo "Could not create the Python environment."
    echo "On Ubuntu or Debian, install it with: sudo apt install python3-venv"
    pause_exit
  fi
fi

if [ ! -f .venv/.installed ] || [ requirements.txt -nt .venv/.installed ]; then
  .venv/bin/python -m pip install --upgrade pip --disable-pip-version-check -q
  if ! .venv/bin/python -m pip install -r requirements.txt --disable-pip-version-check; then
    echo "Installing the libraries failed. Check the internet connection and run this file again."
    pause_exit
  fi
  touch .venv/.installed
fi

echo "Starting AgriSoil at http://localhost:8501  (close this window to stop it)"
exec .venv/bin/python -m streamlit run app.py
