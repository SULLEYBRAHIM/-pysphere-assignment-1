import pytest

from agri.soil import (HIGH, LOW, MEDIUM, SoilSample, analyze, classify_ec,
                       classify_nutrient, classify_ph, lime_requirement,
                       mg_kg_to_kg_ha, nutrient_score, ph_score)


@pytest.mark.parametrize("key,value,expected", [
    ("N", 200, LOW), ("N", 280, MEDIUM), ("N", 560, MEDIUM), ("N", 600, HIGH),
    ("P", 9.9, LOW), ("P", 15, MEDIUM), ("P", 30, HIGH),
    ("K", 100, LOW), ("K", 200, MEDIUM), ("K", 300, HIGH),
    ("OC", 0.4, LOW), ("OC", 0.6, MEDIUM), ("OC", 0.9, HIGH),
])
def test_classify_nutrient(key, value, expected):
    assert classify_nutrient(key, value) == expected


def test_nutrient_score_bands():
    assert nutrient_score("N", 0) == 0
    assert nutrient_score("N", 280) == pytest.approx(60)
    assert nutrient_score("N", 560) == pytest.approx(100)
    assert nutrient_score("N", 900) == 100


def test_ph():
    assert classify_ph(4.2) == "Extremely acidic"
    assert classify_ph(6.8) == "Neutral"
    assert classify_ph(9.0) == "Strongly alkaline"
    assert ph_score(6.5) == 100
    assert ph_score(4.0) == 0
    assert 0 < ph_score(5.0) < 100


def test_ec():
    assert classify_ec(0.4) == "Normal"
    assert classify_ec(5) == "Highly saline"


def test_good_soil_scores_high():
    r = analyze(SoilSample(500, 24, 270, 6.8, 0.74, 0.4))
    assert r.fertility_class == "High"
    assert r.fertility_index >= 80


def test_poor_acid_soil_scores_low_and_gets_lime():
    s = SoilSample(150, 5, 60, 4.8, 0.3, 0.2)
    r = analyze(s)
    assert r.fertility_class in ("Low", "Very low")
    assert any("lime" in a for a in r.advice)
    assert r.status_of("N") == LOW


def test_micronutrient_deficits_flagged():
    r = analyze(SoilSample(300, 15, 150, 6.5, 0.6, 0.5, micros={"Zn": 0.3, "Fe": 10}))
    assert r.micro_deficits == ["Zn"]
    assert any("zinc sulphate" in a for a in r.advice)


def test_saline_soil_advice():
    r = analyze(SoilSample(300, 15, 150, 7.0, 0.6, 5.0))
    assert r.ec_class == "Highly saline"
    assert any("Salinity is high" in a for a in r.advice)


def test_lime_and_unit_conversion():
    assert lime_requirement(5.5) == 1.5
    assert lime_requirement(7.0) == 0
    assert mg_kg_to_kg_ha(100) == pytest.approx(224)
