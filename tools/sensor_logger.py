"""Read a 7-in-1 RS485 soil sensor and append readings to a CSV.

Works on a Raspberry Pi or a PC with a USB-to-RS485 adapter. The CSV can be
uploaded on the app's Soil analysis page (Batch upload tab).

    pip install minimalmodbus
    python tools/sensor_logger.py --port /dev/ttyUSB0 --every 60
    python tools/sensor_logger.py --simulate --count 5      # no hardware

The register map below is the one used by many low-cost NPK/pH/EC sensors
(JXCT-style, Modbus address 1, 4800 baud). Check your sensor's datasheet:
vendors move registers and scale factors around.

These sensors don't measure organic carbon. The value in --oc (default 0.6%)
is written to every row; replace it with a lab figure if you have one.
"""

from __future__ import annotations

import argparse
import csv
import random
import sys
import time
from datetime import datetime
from pathlib import Path

MG_KG_TO_KG_HA = 2.24

# name: (register, scale divisor)
REGISTERS = {
    "moisture": (0x0012, 10),     # %
    "temperature": (0x0013, 10),  # deg C
    "ec_us_cm": (0x0015, 1),      # uS/cm
    "ph": (0x0006, 100),
    "n_mg_kg": (0x001E, 1),
    "p_mg_kg": (0x001F, 1),
    "k_mg_kg": (0x0020, 1),
}

FIELDS = ["sample_id", "timestamp", "nitrogen", "phosphorus", "potassium", "ph",
          "organic_carbon", "ec", "moisture", "temperature"]


def read_sensor(port: str, address: int, baud: int) -> dict[str, float]:
    import minimalmodbus  # imported here so --simulate works without it

    inst = minimalmodbus.Instrument(port, address)
    inst.serial.baudrate = baud
    inst.serial.timeout = 1
    out = {}
    for name, (reg, div) in REGISTERS.items():
        raw = inst.read_register(reg, 0, functioncode=3)
        out[name] = raw / div
        time.sleep(0.05)
    return out


def simulated_reading() -> dict[str, float]:
    return {
        "moisture": round(random.uniform(15, 40), 1),
        "temperature": round(random.uniform(22, 32), 1),
        "ec_us_cm": round(random.uniform(150, 900)),
        "ph": round(random.uniform(5.2, 7.6), 2),
        "n_mg_kg": round(random.uniform(80, 220)),
        "p_mg_kg": round(random.uniform(3, 14)),
        "k_mg_kg": round(random.uniform(40, 140)),
    }


def to_row(sample_id: str, r: dict[str, float], oc: float) -> dict:
    return {
        "sample_id": sample_id,
        "timestamp": datetime.now().isoformat(timespec="seconds"),
        "nitrogen": round(r["n_mg_kg"] * MG_KG_TO_KG_HA, 1),
        "phosphorus": round(r["p_mg_kg"] * MG_KG_TO_KG_HA, 1),
        "potassium": round(r["k_mg_kg"] * MG_KG_TO_KG_HA, 1),
        "ph": r["ph"],
        "organic_carbon": oc,
        "ec": round(r["ec_us_cm"] / 1000, 3),  # uS/cm -> dS/m
        "moisture": r["moisture"],
        "temperature": r["temperature"],
    }


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--port", default="/dev/ttyUSB0")
    ap.add_argument("--address", type=int, default=1)
    ap.add_argument("--baud", type=int, default=4800)
    ap.add_argument("--out", default="data/sensor_readings.csv")
    ap.add_argument("--every", type=float, default=0, help="seconds between readings; 0 = read once per --count")
    ap.add_argument("--count", type=int, default=1, help="readings to take (0 = forever)")
    ap.add_argument("--oc", type=float, default=0.6, help="organic carbon %% to record")
    ap.add_argument("--simulate", action="store_true", help="make up readings instead of using a sensor")
    args = ap.parse_args(argv)

    out = Path(args.out)
    out.parent.mkdir(parents=True, exist_ok=True)
    new_file = not out.exists()

    with out.open("a", newline="") as f:
        w = csv.DictWriter(f, fieldnames=FIELDS)
        if new_file:
            w.writeheader()
        n = 0
        while args.count == 0 or n < args.count:
            try:
                r = simulated_reading() if args.simulate else read_sensor(args.port, args.address, args.baud)
            except Exception as e:
                print(f"Read failed: {e}", file=sys.stderr)
                return 1
            row = to_row(f"S{datetime.now():%Y%m%d%H%M%S}-{n + 1}", r, args.oc)
            w.writerow(row)
            f.flush()
            print(row)
            n += 1
            if args.every and (args.count == 0 or n < args.count):
                time.sleep(args.every)
    print(f"Saved {n} reading(s) to {out}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
