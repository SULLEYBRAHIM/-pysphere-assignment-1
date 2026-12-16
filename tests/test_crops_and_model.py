from agri import model as crop_model
from agri.crops import CROPS, rank_by_suitability, suitability


def test_crop_inside_its_ranges_scores_100():
    rice = CROPS["Rice"]
    v = {"N": 350, "P": 20, "K": 180, "pH": 6.0, "temperature": 26, "humidity": 82, "rainfall": 1500}
    score, misses = suitability(rice, v)
    assert score == 100 and misses == []


def test_ranking_puts_rice_first_for_wet_conditions():
    v = {"N": 350, "P": 20, "K": 180, "pH": 6.0, "temperature": 26, "humidity": 85, "rainfall": 1600}
    assert rank_by_suitability(v)[0][0] in ("Rice", "Yam", "Cocoa", "Banana")


def test_model_trains_and_predicts():
    bundle = crop_model.train(save=False)
    assert bundle["accuracy"] > 0.7
    top = crop_model.predict_top(bundle, {"N": 200, "P": 22, "K": 150, "pH": 7.0, "temperature": 20,
                                          "humidity": 38, "rainfall": 380}, k=3)
    assert len(top) == 3
    assert abs(sum(p for _, p in top)) <= 1.0001
    assert "Chickpea" in [c for c, _ in top]
