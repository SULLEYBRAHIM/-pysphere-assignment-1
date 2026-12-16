"""Crop profiles: growing ranges and typical fertilizer doses.

The ranges are general agronomic values for tropical and subtropical
farming. Doses are kg/ha of N, P2O5 and K2O for a medium-fertility soil;
local extension recommendations should take priority.
"""

from __future__ import annotations

from dataclasses import dataclass


@dataclass(frozen=True)
class CropProfile:
    name: str
    # Preferred available soil nutrient ranges, kg/ha
    n: tuple[float, float]
    p: tuple[float, float]
    k: tuple[float, float]
    ph: tuple[float, float]
    temp: tuple[float, float]       # mean growing-season temperature, deg C
    humidity: tuple[float, float]   # %
    rainfall: tuple[float, float]   # mm over the season
    dose: tuple[float, float, float]  # N, P2O5, K2O kg/ha
    season: str
    days: int  # days to harvest


CROPS: dict[str, CropProfile] = {
    c.name: c
    for c in [
        CropProfile("Rice", (250, 450), (12, 30), (120, 250), (5.0, 7.0), (21, 30), (75, 90), (1000, 2000), (120, 60, 40), "Wet season", 120),
        CropProfile("Wheat", (250, 450), (12, 30), (120, 260), (6.0, 7.5), (12, 25), (40, 70), (350, 650), (120, 60, 40), "Cool season", 120),
        CropProfile("Maize", (300, 550), (14, 30), (140, 280), (5.5, 7.5), (18, 30), (55, 80), (500, 900), (150, 75, 40), "Warm season", 100),
        CropProfile("Sorghum", (200, 400), (10, 22), (110, 240), (5.5, 8.0), (25, 33), (40, 65), (400, 700), (80, 40, 40), "Warm season", 110),
        CropProfile("Pearl millet", (150, 330), (8, 20), (100, 220), (6.0, 8.0), (27, 35), (35, 60), (250, 550), (80, 40, 40), "Warm season", 85),
        CropProfile("Cotton", (280, 500), (12, 28), (150, 300), (5.8, 8.0), (21, 32), (50, 75), (600, 1100), (100, 50, 50), "Warm season", 170),
        CropProfile("Sugarcane", (350, 600), (15, 35), (180, 350), (6.0, 7.8), (24, 34), (65, 85), (1200, 2200), (250, 115, 115), "Year round", 330),
        CropProfile("Groundnut", (150, 300), (15, 35), (110, 250), (6.0, 7.0), (24, 32), (50, 70), (500, 900), (25, 50, 45), "Warm season", 110),
        CropProfile("Soybean", (150, 320), (15, 32), (120, 260), (6.0, 7.2), (20, 30), (60, 80), (450, 800), (30, 60, 40), "Warm season", 100),
        CropProfile("Chickpea", (130, 280), (14, 30), (110, 230), (6.0, 8.0), (15, 26), (25, 50), (250, 500), (20, 40, 20), "Cool season", 110),
        CropProfile("Beans", (150, 300), (14, 30), (120, 250), (6.0, 7.0), (16, 27), (50, 70), (350, 600), (40, 60, 40), "Mild season", 85),
        CropProfile("Cassava", (150, 330), (8, 22), (150, 320), (5.0, 6.8), (25, 32), (60, 85), (1000, 1800), (75, 50, 75), "Year round", 300),
        CropProfile("Potato", (300, 550), (18, 40), (200, 350), (5.0, 6.5), (14, 22), (65, 85), (450, 750), (180, 80, 100), "Cool season", 100),
        CropProfile("Tomato", (300, 520), (18, 38), (180, 330), (6.0, 7.0), (20, 28), (55, 75), (450, 750), (120, 60, 60), "Mild season", 110),
        CropProfile("Onion", (250, 450), (16, 32), (160, 300), (6.0, 7.5), (15, 25), (50, 70), (350, 650), (100, 50, 50), "Cool season", 130),
        CropProfile("Banana", (350, 600), (14, 32), (250, 450), (5.5, 7.5), (25, 32), (70, 90), (1200, 2500), (200, 60, 300), "Year round", 330),
        CropProfile("Cocoa", (250, 450), (10, 25), (150, 300), (5.0, 7.0), (22, 30), (75, 95), (1500, 2500), (60, 40, 80), "Year round", 365),
        CropProfile("Yam", (200, 400), (10, 25), (150, 300), (5.5, 7.0), (25, 30), (60, 85), (1000, 1500), (60, 40, 60), "Wet season", 240),
    ]
}

FEATURES = ["N", "P", "K", "pH", "temperature", "humidity", "rainfall"]


def suitability(crop: CropProfile, values: dict[str, float]) -> tuple[float, list[str]]:
    """Share of conditions inside the crop's range (0..100) and the misses.

    A value just outside a range gets partial credit so that a pH of 5.9
    for a 6.0 minimum is not treated like a pH of 4.
    """
    ranges = {
        "N": crop.n, "P": crop.p, "K": crop.k, "pH": crop.ph,
        "temperature": crop.temp, "humidity": crop.humidity, "rainfall": crop.rainfall,
    }
    total = 0.0
    misses = []
    for key, (lo, hi) in ranges.items():
        if key not in values or values[key] is None:
            continue
        v = values[key]
        width = hi - lo
        if lo <= v <= hi:
            total += 1.0
            continue
        gap = (lo - v) if v < lo else (v - hi)
        credit = max(0.0, 1.0 - gap / width)
        total += credit
        direction = "low" if v < lo else "high"
        misses.append(f"{key} {direction} ({v:g} vs {lo:g}-{hi:g})")
    used = sum(1 for k in ranges if k in values and values[k] is not None)
    return (round(100.0 * total / used, 1) if used else 0.0), misses


def rank_by_suitability(values: dict[str, float]) -> list[tuple[str, float, list[str]]]:
    rows = []
    for crop in CROPS.values():
        score, misses = suitability(crop, values)
        rows.append((crop.name, score, misses))
    rows.sort(key=lambda r: r[1], reverse=True)
    return rows
