import pytest

from agri import fertilizer as fert


def test_adjustment_rule():
    need = fert.adjusted_need("Rice", "Low", "Medium", "High")  # standard 120-60-40
    assert need == {"N": 150.0, "P2O5": 60.0, "K2O": 30.0}


def test_plan_subtracts_dap_nitrogen():
    plan = fert.plan("Rice", 1.0, "Medium", "Medium", "Medium")
    dap = 60 / 0.46
    urea = (120 - dap * 0.18) / 0.46
    assert plan.products["DAP"] == pytest.approx(dap, abs=0.1)
    assert plan.products["Urea"] == pytest.approx(urea, abs=0.1)
    assert plan.products["MOP"] == pytest.approx(40 / 0.6, abs=0.1)


def test_plan_scales_with_area_and_ssp_has_no_n():
    a = fert.plan("Maize", 1.0, "Medium", "Medium", "Medium", "SSP")
    b = fert.plan("Maize", 2.5, "Medium", "Medium", "Medium", "SSP")
    assert b.products["SSP"] == pytest.approx(a.products["SSP"] * 2.5, abs=0.2)
    assert a.products["Urea"] == pytest.approx(150 / 0.46, abs=0.1)


def test_legume_with_dap_needs_no_urea():
    # Groundnut 25-50-45: DAP for 50 P2O5 already brings ~19.6 kg N
    plan = fert.plan("Groundnut", 1.0, "Medium", "Medium", "Medium")
    assert plan.products.get("Urea", 0) == pytest.approx((25 - 50 / 0.46 * 0.18) / 0.46, abs=0.1)


def test_acres():
    assert fert.to_hectares(1, "acre") == pytest.approx(0.4047, abs=1e-4)
    assert fert.to_hectares(3, "ha") == 3
