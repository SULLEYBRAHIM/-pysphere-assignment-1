"""Turn a crop's nutrient dose and a soil test into fertilizer bags.

Soil-test adjustment: a Low soil status gets 125% of the standard dose,
Medium gets 100%, High gets 75%. This is the general rule used with
soil health cards when a crop-specific target-yield equation is not
available.
"""

from __future__ import annotations

from dataclasses import dataclass

from .crops import CROPS
from .soil import HIGH, LOW, MEDIUM

ADJUST = {LOW: 1.25, MEDIUM: 1.0, HIGH: 0.75}

HA_PER_ACRE = 0.404686
BAG_KG = 50

# Nutrient content as fractions: (N, P2O5, K2O)
PRODUCTS = {
    "Urea": (0.46, 0.0, 0.0),
    "DAP": (0.18, 0.46, 0.0),
    "SSP": (0.0, 0.16, 0.0),
    "MOP": (0.0, 0.0, 0.60),
    "NPK 15-15-15": (0.15, 0.15, 0.15),
}


@dataclass
class FertilizerPlan:
    crop: str
    area_ha: float
    need: dict[str, float]          # kg/ha of N, P2O5, K2O
    products: dict[str, float]      # kg for the whole area
    schedule: list[tuple[str, str]]  # (timing, what to apply)

    @property
    def bags(self) -> dict[str, float]:
        return {k: round(v / BAG_KG, 1) for k, v in self.products.items()}


def adjusted_need(crop_name: str, n_status: str, p_status: str, k_status: str) -> dict[str, float]:
    n, p2o5, k2o = CROPS[crop_name].dose
    return {
        "N": round(n * ADJUST[n_status], 1),
        "P2O5": round(p2o5 * ADJUST[p_status], 1),
        "K2O": round(k2o * ADJUST[k_status], 1),
    }


def plan(
    crop_name: str,
    area_ha: float,
    n_status: str,
    p_status: str,
    k_status: str,
    p_source: str = "DAP",
) -> FertilizerPlan:
    """Plan using urea + DAP (or SSP) + MOP.

    With DAP, the N it carries is subtracted from the urea amount.
    """
    need = adjusted_need(crop_name, n_status, p_status, k_status)

    per_ha: dict[str, float] = {}
    n_left = need["N"]

    if need["P2O5"] > 0:
        p_frac = PRODUCTS[p_source][1]
        p_kg = need["P2O5"] / p_frac
        per_ha[p_source] = p_kg
        n_left -= p_kg * PRODUCTS[p_source][0]

    if n_left > 0:
        per_ha["Urea"] = n_left / PRODUCTS["Urea"][0]

    if need["K2O"] > 0:
        per_ha["MOP"] = need["K2O"] / PRODUCTS["MOP"][2]

    products = {k: round(v * area_ha, 1) for k, v in per_ha.items()}

    urea_total = products.get("Urea", 0.0)
    schedule = [
        ("At sowing / planting (basal)",
         _join([
             f"all {p_source} ({products.get(p_source, 0):g} kg)" if p_source in products else "",
             f"all MOP ({products.get('MOP', 0):g} kg)" if "MOP" in products else "",
             f"1/3 of urea ({urea_total / 3:.1f} kg)" if urea_total else "",
         ])),
    ]
    if urea_total:
        schedule.append(("3-5 weeks after sowing", f"1/3 of urea ({urea_total / 3:.1f} kg)"))
        schedule.append(("At flowering / panicle start", f"1/3 of urea ({urea_total / 3:.1f} kg)"))

    return FertilizerPlan(crop_name, area_ha, need, products, schedule)


def _join(parts: list[str]) -> str:
    parts = [p for p in parts if p]
    return ", ".join(parts) if parts else "nothing"


def to_hectares(area: float, unit: str) -> float:
    return area * HA_PER_ACRE if unit == "acre" else area
