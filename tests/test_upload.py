import io

import pandas as pd
import pytest

from agri.upload import SoilFileError, TEMPLATE, analyze_table, parse, read_file


def csv(text: str) -> pd.DataFrame:
    return read_file(io.StringIO(text), "x.csv")


def test_template_parses_unchanged():
    t = parse(TEMPLATE)
    assert list(t.data.nitrogen) == [240, 410]
    assert t.data.loc[0, "field"] == "North plot"
    assert t.notes == []


def test_lab_style_headers_and_units():
    df = csv("Lab No,Avail. N (mg/kg),Olsen P (ppm),Exch. K (mg/kg),pH (1:2.5),OM (%),EC (uS/cm)\n"
             "L-01,100,10,50,6.2,1.724,500\n")
    t = parse(df)
    r = t.data.iloc[0]
    assert r.sample_id == "L-01"
    assert r.nitrogen == pytest.approx(224)
    assert r.phosphorus == pytest.approx(22.4)
    assert r.organic_carbon == pytest.approx(1.0)
    assert r.ec == pytest.approx(0.5)
    assert any("mg/kg" in n for n in t.notes)
    assert r.potassium == pytest.approx(112)
    assert t.ignored == []


def test_oxides_converted():
    t = parse(csv("N,P2O5,K2O,pH\n300,50,200,6.5\n"))
    assert t.data.phosphorus.iloc[0] == pytest.approx(50 * 0.4364)
    assert t.data.potassium.iloc[0] == pytest.approx(200 * 0.8301)


def test_semicolon_and_decimal_comma():
    t = parse(csv("N;P;K;pH;OC;EC\n300;15,5;150;6,4;0,6;0,4\n"))
    assert t.data.phosphorus.iloc[0] == pytest.approx(15.5)
    assert t.data.ph.iloc[0] == pytest.approx(6.4)


def test_forced_mg_kg_unit():
    t = parse(csv("N,P,K,pH,OC,EC\n100,10,50,6.5,0.6,0.4\n"), nutrient_unit="mg/kg")
    assert t.data.nitrogen.iloc[0] == pytest.approx(224)


def test_missing_oc_and_ec_are_assumed_and_flagged():
    t = parse(csv("N,P,K,pH\n300,15,150,6.5\n"))
    assert t.data.organic_carbon.iloc[0] == 0.6
    assert sum("assumed" in n for n in t.notes) == 2


def test_bad_rows_skipped_and_missing_columns_rejected():
    t = parse(csv("N,P,K,pH,OC,EC\n300,15,150,6.5,0.6,0.4\nn/a,15,150,6.5,0.6,0.4\n"))
    assert len(t.data) == 1 and any("Skipped 1" in n for n in t.notes)
    with pytest.raises(SoilFileError, match="ph"):
        parse(csv("N,P,K\n1,2,3\n"))


def test_excel_roundtrip(tmp_path):
    path = tmp_path / "soil.xlsx"
    TEMPLATE.to_excel(path, index=False)
    with open(path, "rb") as f:
        t = parse(read_file(f, "soil.xlsx"))
    assert len(t.data) == 2


def test_analyze_table_adds_results():
    out = analyze_table(parse(TEMPLATE).data)
    assert list(out["N"]) == ["Low", "Medium"]
    assert out["Fertility index"].iloc[1] > out["Fertility index"].iloc[0]
