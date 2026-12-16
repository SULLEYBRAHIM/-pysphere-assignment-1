import io

import pytest
from pypdf import PdfReader

from agri import fertilizer as fert
from agri.db import FarmDB
from agri.report import clean, farm_report_pdf, field_report_pdf, money, soil_report_pdf
from agri.soil import SoilSample, analyze


def text_of(pdf_bytes: bytes) -> str:
    return "\n".join(p.extract_text() for p in PdfReader(io.BytesIO(pdf_bytes)).pages)


@pytest.fixture
def demo_db():
    db = FarmDB(":memory:")
    db.load_demo()
    return db


def test_clean_handles_symbols_core_fonts_cannot_draw():
    assert clean("P₂O₅ – GH₵ ≥ 5") == "P2O5 - GHS >= 5"
    assert money(1234.5, "GH₵") == "GHS 1,234.50"
    assert money(10, "$") == "$10.00"


def test_soil_report_contents():
    s = SoilSample(220, 8, 95, 5.2, 0.42, 0.3, 22, {"Zn": 0.4})
    r = analyze(s)
    plan = fert.plan("Maize", 2.5, r.status_of("N"), r.status_of("P"), r.status_of("K"))
    pdf = soil_report_pdf(s, r, farm_name="Test Farm", field_name="Plot 1", test_date="2026-12-16",
                          plan=plan, prices={"Urea": 30, "DAP": 45, "MOP": 35}, currency="₦")
    assert pdf.startswith(b"%PDF")
    text = text_of(pdf)
    for expected in ["Soil test report", "Test Farm", "Plot 1", "Fertilizer plan: Maize",
                     "agricultural lime", "Zinc deficient", "NGN", "Crops that fit"]:
        assert expected in text, expected


def test_soil_report_without_plan_or_extras():
    pdf = soil_report_pdf(SoilSample(300, 15, 150, 6.5, 0.6, 0.5))
    text = text_of(pdf)
    assert "Fertilizer plan" not in text
    assert "Single sample" in text


def test_field_report(demo_db):
    fid = int(demo_db.fields().query("name == 'North plot'").id.iloc[0])
    text = text_of(field_report_pdf(demo_db, fid, farm_name="Demo"))
    assert "Field report: North plot" in text
    assert "Soil test history" in text
    assert "River field" not in text  # only this field's records


def test_farm_report(demo_db):
    text = text_of(farm_report_pdf(demo_db, farm_name="Demo", currency="$", area_unit="acre"))
    for expected in ["Farm report", "Hill garden", "River field", "North plot",
                     "Processing", "Sales", "Stock", "acre"]:
        assert expected in text, expected


def test_reports_on_empty_farm():
    db = FarmDB(":memory:")
    assert "No fields recorded" in text_of(farm_report_pdf(db))
    fid = db.add_field("Bare", 1.0)
    text = text_of(field_report_pdf(db, fid))
    assert "No soil tests saved" in text and "No harvests recorded" in text


def test_settings_roundtrip():
    db = FarmDB(":memory:")
    assert db.get_setting("farm_name", "x") == "x"
    db.set_setting("farm_name", "Hilltop")
    db.set_setting("farm_name", "Hilltop Farm")
    assert db.get_setting("farm_name") == "Hilltop Farm"
