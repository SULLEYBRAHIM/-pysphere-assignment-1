import pytest

from agri.db import FarmDB
from agri.soil import SoilSample, analyze


@pytest.fixture
def db():
    return FarmDB(":memory:")


def test_full_flow(db):
    fid = db.add_field("Plot A", 2.0, "Loam")
    s = SoilSample(300, 15, 150, 6.5, 0.6, 0.5)
    db.add_soil_test(fid, "2026-01-10", s, analyze(s))
    hid = db.add_harvest(fid, "Maize", "2026-06-01", 6000)
    db.add_processing(hid, "Drying", "2026-06-02", 6000, 5400)
    db.add_sale(hid, "2026-06-10", 3000, 0.3, "Co-op")

    assert db.harvests().yield_kg_ha.iloc[0] == 3000
    assert db.processing().loss_pct.iloc[0] == 10.0
    assert db.sales().revenue.iloc[0] == 900
    stock = db.stock().iloc[0]
    assert stock.remaining_kg == 6000 - 600 - 3000


def test_deleting_field_cascades(db):
    fid = db.add_field("Plot B", 1.0)
    hid = db.add_harvest(fid, "Rice", "2026-01-01", 100)
    db.add_sale(hid, "2026-01-02", 50, 1.0)
    db.delete_field(fid)
    assert db.harvests().empty and db.sales().empty


def test_demo_loads_once(db):
    db.load_demo()
    db.load_demo()
    assert len(db.fields()) == 3
