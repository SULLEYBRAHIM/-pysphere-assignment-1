"""Soil test interpretation.

Thresholds follow the ranges commonly used on soil health cards for
available nutrients (kg/ha) and organic carbon (%). They are general
guide values; local labs and extension services may use slightly
different cut-offs for specific soils.
"""

from __future__ import annotations

from dataclasses import dataclass, field

LOW, MEDIUM, HIGH = "Low", "Medium", "High"

# (low_below, high_above) for each nutrient. Between them is Medium.
NUTRIENT_LIMITS = {
    "N": (280.0, 560.0),   # available nitrogen, kg/ha
    "P": (10.0, 25.0),     # available phosphorus, kg/ha
    "K": (110.0, 280.0),   # available potassium, kg/ha
    "OC": (0.5, 0.75),     # organic carbon, %
}

NUTRIENT_NAMES = {
    "N": "Nitrogen (N)",
    "P": "Phosphorus (P)",
    "K": "Potassium (K)",
    "OC": "Organic carbon",
}

# Micronutrient critical limits (DTPA-extractable, mg/kg). Below = deficient.
MICRO_LIMITS = {
    "Zn": 0.6,
    "Fe": 4.5,
    "Mn": 2.0,
    "Cu": 0.2,
    "B": 0.5,   # hot-water soluble boron
    "S": 10.0,  # available sulphur
}


@dataclass
class SoilSample:
    nitrogen: float
    phosphorus: float
    potassium: float
    ph: float
    organic_carbon: float
    ec: float  # electrical conductivity, dS/m
    moisture: float | None = None  # %
    micros: dict[str, float] = field(default_factory=dict)


@dataclass
class NutrientResult:
    key: str
    name: str
    value: float
    unit: str
    status: str
    score: float  # 0..100


@dataclass
class SoilReport:
    nutrients: list[NutrientResult]
    ph_class: str
    ph_score: float
    ec_class: str
    ec_score: float
    fertility_index: float
    fertility_class: str
    micro_deficits: list[str]
    advice: list[str]

    def status_of(self, key: str) -> str:
        for n in self.nutrients:
            if n.key == key:
                return n.status
        raise KeyError(key)


def classify_nutrient(key: str, value: float) -> str:
    low, high = NUTRIENT_LIMITS[key]
    if value < low:
        return LOW
    if value > high:
        return HIGH
    return MEDIUM


def nutrient_score(key: str, value: float) -> float:
    """Score 0..100. Reaches 100 at the top of the medium band.

    Excess is not penalised here; very high values are flagged in advice.
    """
    low, high = NUTRIENT_LIMITS[key]
    if value <= 0:
        return 0.0
    if value < low:
        return 60.0 * value / low
    if value <= high:
        return 60.0 + 40.0 * (value - low) / (high - low)
    return 100.0


def classify_ph(ph: float) -> str:
    if ph < 4.5:
        return "Extremely acidic"
    if ph < 5.5:
        return "Strongly acidic"
    if ph < 6.0:
        return "Moderately acidic"
    if ph < 6.5:
        return "Slightly acidic"
    if ph <= 7.5:
        return "Neutral"
    if ph <= 8.5:
        return "Moderately alkaline"
    return "Strongly alkaline"


def ph_score(ph: float) -> float:
    """100 between 6.0 and 7.5, falling off linearly to 0 at 4.0 and 10.0."""
    if 6.0 <= ph <= 7.5:
        return 100.0
    if ph < 6.0:
        return max(0.0, 100.0 * (ph - 4.0) / 2.0)
    return max(0.0, 100.0 * (10.0 - ph) / 2.5)


def classify_ec(ec: float) -> str:
    if ec < 1.0:
        return "Normal"
    if ec < 2.0:
        return "Slightly saline"
    if ec < 4.0:
        return "Moderately saline"
    return "Highly saline"


def ec_score(ec: float) -> float:
    if ec < 1.0:
        return 100.0
    if ec >= 8.0:
        return 0.0
    return max(0.0, 100.0 - (ec - 1.0) * (100.0 / 7.0))


def fertility_class(index: float) -> str:
    if index >= 80:
        return "High"
    if index >= 60:
        return "Medium"
    if index >= 40:
        return "Low"
    return "Very low"


# Weights for the overall fertility index. They add up to 1.
WEIGHTS = {"N": 0.25, "P": 0.20, "K": 0.20, "OC": 0.15, "pH": 0.12, "EC": 0.08}


def analyze(sample: SoilSample) -> SoilReport:
    values = {
        "N": sample.nitrogen,
        "P": sample.phosphorus,
        "K": sample.potassium,
        "OC": sample.organic_carbon,
    }
    units = {"N": "kg/ha", "P": "kg/ha", "K": "kg/ha", "OC": "%"}

    nutrients = [
        NutrientResult(
            key=k,
            name=NUTRIENT_NAMES[k],
            value=v,
            unit=units[k],
            status=classify_nutrient(k, v),
            score=nutrient_score(k, v),
        )
        for k, v in values.items()
    ]

    p_score = ph_score(sample.ph)
    e_score = ec_score(sample.ec)

    index = sum(WEIGHTS[n.key] * n.score for n in nutrients)
    index += WEIGHTS["pH"] * p_score + WEIGHTS["EC"] * e_score
    index = round(index, 1)

    deficits = [
        el for el, limit in MICRO_LIMITS.items()
        if el in sample.micros and sample.micros[el] is not None
        and sample.micros[el] < limit
    ]

    report = SoilReport(
        nutrients=nutrients,
        ph_class=classify_ph(sample.ph),
        ph_score=p_score,
        ec_class=classify_ec(sample.ec),
        ec_score=e_score,
        fertility_index=index,
        fertility_class=fertility_class(index),
        micro_deficits=deficits,
        advice=[],
    )
    report.advice = build_advice(sample, report)
    return report


MICRO_FIX = {
    "Zn": "Zinc deficient: apply zinc sulphate at 25 kg/ha once every 2-3 seasons.",
    "Fe": "Iron deficient: foliar spray of 0.5% ferrous sulphate, 2-3 sprays at 10-day intervals.",
    "Mn": "Manganese deficient: foliar spray of 0.5% manganese sulphate.",
    "Cu": "Copper deficient: apply copper sulphate at 5 kg/ha.",
    "B": "Boron deficient: apply borax at 10 kg/ha, or a 0.2% borax foliar spray.",
    "S": "Sulphur deficient: apply gypsum or elemental sulphur (20-40 kg S/ha), or use single super phosphate as the P source.",
}


def build_advice(sample: SoilSample, report: SoilReport) -> list[str]:
    tips: list[str] = []

    if report.status_of("N") == LOW:
        tips.append("Nitrogen is low: split nitrogen into 2-3 doses and grow a legume in the rotation.")
    elif report.status_of("N") == HIGH:
        tips.append("Nitrogen is high: cut the nitrogen dose by about a quarter to avoid lodging and leaching.")

    if report.status_of("P") == LOW:
        tips.append("Phosphorus is low: place DAP or SSP near the seed row at sowing, where roots reach it early.")
    elif report.status_of("P") == HIGH:
        tips.append("Phosphorus is high: skip or reduce P this season; excess P ties up zinc.")

    if report.status_of("K") == LOW:
        tips.append("Potassium is low: apply muriate of potash (MOP); return crop residues to the field.")

    if report.status_of("OC") == LOW:
        tips.append("Organic carbon is low: add 5-10 t/ha farmyard manure or compost, and avoid burning residues.")

    if sample.ph < 5.5:
        lime = lime_requirement(sample.ph)
        tips.append(f"Soil is acidic (pH {sample.ph:.1f}): apply about {lime:.1f} t/ha of agricultural lime, 2-4 weeks before sowing.")
    elif sample.ph < 6.0:
        tips.append(f"Soil is moderately acidic (pH {sample.ph:.1f}): a light liming of about 1 t/ha helps most crops.")
    elif sample.ph > 8.5:
        gypsum = gypsum_requirement(sample.ph)
        tips.append(f"Soil is strongly alkaline (pH {sample.ph:.1f}): apply about {gypsum:.1f} t/ha of gypsum and improve drainage.")
    elif sample.ph > 7.5:
        tips.append("Soil is alkaline: use ammonium sulphate as the N source and watch for zinc and iron deficiency.")

    if sample.ec >= 4.0:
        tips.append("Salinity is high: leach salts with good-quality water, improve drainage, and grow tolerant crops (barley, cotton, sugar beet).")
    elif sample.ec >= 2.0:
        tips.append("Moderate salinity: avoid sensitive crops such as beans and onion; irrigate lightly and often.")

    if sample.moisture is not None:
        if sample.moisture < 15:
            tips.append(f"Soil moisture is {sample.moisture:.0f}%: irrigate before sowing or fertilizing.")
        elif sample.moisture > 45:
            tips.append(f"Soil moisture is {sample.moisture:.0f}%: wait for the field to drain before applying fertilizer.")

    for el in report.micro_deficits:
        tips.append(MICRO_FIX[el])

    if not tips:
        tips.append("The soil is in good shape. Keep doing maintenance doses and retest in 2-3 years.")
    return tips


def lime_requirement(ph: float, target: float = 6.5) -> float:
    """Rough lime need in t/ha CaCO3 for a medium-textured soil.

    About 1.5 t/ha per pH unit raised. A buffer pH test gives the real figure.
    """
    return round(max(0.0, (target - ph) * 1.5), 1)


def gypsum_requirement(ph: float) -> float:
    """Rough gypsum need in t/ha for sodic soils, scaled by pH above 8.5."""
    return round(max(0.0, (ph - 8.5) * 5.0 + 2.5), 1)


# Most soil sensors report N, P and K in mg/kg (ppm). For the top 15 cm of
# soil at a bulk density of about 1.5 g/cm3, one hectare holds about 2,240 t
# of soil, so 1 mg/kg is about 2.24 kg/ha.
MG_KG_TO_KG_HA = 2.24


def mg_kg_to_kg_ha(value: float) -> float:
    return value * MG_KG_TO_KG_HA
