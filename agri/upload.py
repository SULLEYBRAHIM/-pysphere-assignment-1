"""Read soil test files from labs, test kits and sensors.

Accepts CSV or Excel. Column names are matched loosely, so "Nitrogen (kg/ha)",
"Avail. N", "N" and "nitrogen" all work, and units are converted when the
header says what they are:

* N, P, K in mg/kg or ppm are multiplied by 2.24 to give kg/ha;
* P2O5 is converted to P (x 0.4364) and K2O to K (x 0.8301);
* organic matter (OM) is converted to organic carbon (/ 1.724);
* EC in uS/cm or mS/m is converted to dS/m.
"""

from __future__ import annotations

import re
from dataclasses import dataclass, field

import pandas as pd

from .soil import MG_KG_TO_KG_HA, SoilSample, analyze

P2O5_TO_P = 0.4364
K2O_TO_K = 0.8301
OM_TO_OC = 1 / 1.724

# Normalised header -> standard column. Headers are lower-cased, with units in
# brackets removed and other punctuation turned into "_".
ALIASES = {
    "sample_id": ["sample_id", "sample", "sample_no", "sample_number", "id", "lab_no", "lab_id", "code"],
    "field": ["field", "field_name", "plot", "farm_field", "block"],
    "date": ["date", "test_date", "sampling_date", "sample_date", "timestamp", "collected"],
    "nitrogen": ["nitrogen", "n", "available_n", "avail_n", "available_nitrogen", "n_available"],
    "phosphorus": ["phosphorus", "p", "available_p", "avail_p", "olsen_p", "bray_p", "available_phosphorus"],
    "p2o5": ["p2o5", "available_p2o5", "phosphate"],
    "potassium": ["potassium", "k", "available_k", "avail_k", "exchangeable_k", "exch_k",
                  "available_potassium", "exchangeable_potassium"],
    "k2o": ["k2o", "available_k2o", "potash"],
    "ph": ["ph", "soil_ph", "ph_h2o", "ph_water", "ph_1_2_5", "reaction"],
    "organic_carbon": ["organic_carbon", "oc", "org_c", "soc", "organic_c", "carbon"],
    "organic_matter": ["organic_matter", "om", "som", "org_matter"],
    "ec": ["ec", "electrical_conductivity", "conductivity", "salinity", "ec_1_2_5"],
    "moisture": ["moisture", "soil_moisture", "mc", "water_content", "humidity"],
}
_LOOKUP = {alias: std for std, names in ALIASES.items() for alias in names}

REQUIRED = ["nitrogen", "phosphorus", "potassium", "ph"]
ASSUMED = {"organic_carbon": 0.6, "ec": 0.5}

TEMPLATE = pd.DataFrame([
    {"sample_id": "A1", "field": "North plot", "date": "2026-03-01", "nitrogen": 240, "phosphorus": 9,
     "potassium": 100, "ph": 5.3, "organic_carbon": 0.4, "ec": 0.3, "moisture": 20},
    {"sample_id": "A2", "field": "River field", "date": "2026-03-01", "nitrogen": 410, "phosphorus": 21,
     "potassium": 230, "ph": 6.8, "organic_carbon": 0.8, "ec": 0.6, "moisture": 28},
])


@dataclass
class ParsedTable:
    data: pd.DataFrame                    # standard columns, kg/ha, %, dS/m
    mapping: dict[str, str]               # original header -> standard column
    notes: list[str] = field(default_factory=list)
    ignored: list[str] = field(default_factory=list)


class SoilFileError(ValueError):
    pass


def _norm(header: str) -> tuple[str, str]:
    """Return (key, unit text) for a header like 'Avail. N (mg/kg)'."""
    h = str(header).strip().lower()
    units = " ".join(re.findall(r"[\(\[]([^\)\]]*)[\)\]]", h))
    h = re.sub(r"[\(\[][^\)\]]*[\)\]]", " ", h)
    h = h.replace("µ", "u").replace("%", " ")
    for unit_word in ["mg/kg", "kg/ha", "ppm", "ds/m", "us/cm", "ms/cm", "ms/m"]:
        if unit_word in h:
            units += " " + unit_word
            h = h.replace(unit_word, " ")
    key = re.sub(r"[^a-z0-9]+", "_", h).strip("_")
    key = re.sub(r"^(avail|available)_?", "available_", key) if key.startswith("avail") else key
    key = key.replace("available__", "available_")
    return key, units.replace("µ", "u")


def read_file(file, filename: str = "") -> pd.DataFrame:
    name = (filename or getattr(file, "name", "")).lower()
    try:
        if name.endswith((".xlsx", ".xlsm", ".xls")):
            return pd.read_excel(file)
        return pd.read_csv(file, sep=None, engine="python")  # sniffs , ; or tab
    except Exception as e:
        raise SoilFileError(f"Could not read the file: {e}") from e


def parse(df: pd.DataFrame, nutrient_unit: str = "auto") -> ParsedTable:
    """Map columns and convert units. nutrient_unit: 'auto', 'kg/ha' or 'mg/kg'."""
    df = df.dropna(how="all")
    if df.empty:
        raise SoilFileError("The file has no rows.")

    mapping, units, ignored = {}, {}, []
    for col in df.columns:
        key, unit = _norm(col)
        std = _LOOKUP.get(key)
        if std is None and key.startswith("available_"):
            std = _LOOKUP.get(key.removeprefix("available_"))
        if std and std not in mapping.values():
            mapping[col] = std
            units[std] = unit
        else:
            ignored.append(str(col))

    out = pd.DataFrame(index=df.index)
    for col, std in mapping.items():
        out[std] = df[col]
    notes: list[str] = []

    for col in ["nitrogen", "phosphorus", "potassium", "p2o5", "k2o", "ph", "organic_carbon",
                "organic_matter", "ec", "moisture"]:
        if col in out:
            out[col] = pd.to_numeric(
                out[col].astype(str).str.replace(",", ".", regex=False).str.extract(r"(-?\d+\.?\d*)")[0],
                errors="coerce")

    # Oxide forms -> elements
    if "phosphorus" not in out and "p2o5" in out:
        out["phosphorus"] = out.pop("p2o5") * P2O5_TO_P
        units["phosphorus"] = units.get("p2o5", "")
        notes.append("Converted P2O5 to P (x 0.4364).")
    if "potassium" not in out and "k2o" in out:
        out["potassium"] = out.pop("k2o") * K2O_TO_K
        units["potassium"] = units.get("k2o", "")
        notes.append("Converted K2O to K (x 0.8301).")
    out = out.drop(columns=[c for c in ("p2o5", "k2o") if c in out])

    missing = [c for c in REQUIRED if c not in out]
    if missing:
        raise SoilFileError(
            "Missing columns for: " + ", ".join(missing)
            + ". Name them nitrogen, phosphorus, potassium and ph (or N, P, K, pH)."
        )

    # Nutrient units
    for col in ("nitrogen", "phosphorus", "potassium"):
        u = units.get(col, "")
        is_mg = nutrient_unit == "mg/kg" or (nutrient_unit == "auto" and ("mg/kg" in u or "ppm" in u))
        if is_mg:
            out[col] = out[col] * MG_KG_TO_KG_HA
    if nutrient_unit == "mg/kg" or (nutrient_unit == "auto" and any(
            "mg/kg" in units.get(c, "") or "ppm" in units.get(c, "") for c in ("nitrogen", "phosphorus", "potassium"))):
        notes.append("Converted N, P and K from mg/kg to kg/ha (x 2.24).")

    # Organic matter -> organic carbon
    if "organic_carbon" not in out and "organic_matter" in out:
        out["organic_carbon"] = out["organic_matter"] * OM_TO_OC
        notes.append("Converted organic matter to organic carbon (divided by 1.724).")
    out = out.drop(columns=[c for c in ("organic_matter",) if c in out])

    # EC units
    if "ec" in out:
        u = units.get("ec", "")
        if "us/cm" in u:
            out["ec"] = out["ec"] / 1000
            notes.append("Converted EC from uS/cm to dS/m.")
        elif "ms/m" in u:
            out["ec"] = out["ec"] / 100
            notes.append("Converted EC from mS/m to dS/m.")

    for col, value in ASSUMED.items():
        if col not in out:
            out[col] = value
            notes.append(f"No {col.replace('_', ' ')} column: assumed {value} for every sample. "
                         "The score is less reliable for these.")
        elif out[col].isna().any():
            n = int(out[col].isna().sum())
            out[col] = out[col].fillna(value)
            notes.append(f"{n} row(s) had no {col.replace('_', ' ')}: assumed {value}.")

    bad = out[REQUIRED].isna().any(axis=1)
    if bad.all():
        raise SoilFileError("No row has numbers for all of N, P, K and pH.")
    if bad.any():
        notes.append(f"Skipped {int(bad.sum())} row(s) with a blank or non-numeric N, P, K or pH.")
        out = out[~bad]

    if "sample_id" not in out:
        out.insert(0, "sample_id", [f"S{i + 1}" for i in range(len(out))])
    if "date" in out:
        out["date"] = pd.to_datetime(out["date"], errors="coerce").dt.date

    return ParsedTable(out.reset_index(drop=True), mapping, notes, ignored)


def to_sample(row: pd.Series) -> SoilSample:
    moisture = row.get("moisture")
    return SoilSample(
        float(row.nitrogen), float(row.phosphorus), float(row.potassium), float(row.ph),
        float(row.organic_carbon), float(row.ec),
        None if moisture is None or pd.isna(moisture) else float(moisture),
    )


def analyze_table(data: pd.DataFrame) -> pd.DataFrame:
    rows = []
    for _, r in data.iterrows():
        rep = analyze(to_sample(r))
        rows.append({
            "Fertility index": rep.fertility_index, "Fertility class": rep.fertility_class,
            "N": rep.status_of("N"), "P": rep.status_of("P"), "K": rep.status_of("K"),
            "OC": rep.status_of("OC"), "pH class": rep.ph_class, "EC class": rep.ec_class,
            "Top advice": rep.advice[0],
        })
    shown = data.copy()
    for c in ("nitrogen", "phosphorus", "potassium", "organic_carbon", "ec"):
        shown[c] = shown[c].round(2)
    return pd.concat([shown, pd.DataFrame(rows)], axis=1)
