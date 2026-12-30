import numpy as np

from pharmaos_ai.backtest import backtest, best
from pharmaos_ai.forecast import MIN_POINTS, forecast_series
from pharmaos_ai.models import candidate_models


def test_too_little_history_gives_no_forecast():
    r = forecast_series([5] * (MIN_POINTS - 1), 4)
    assert r["status"] == "insufficient_data"
    assert r["p50"] is None
    assert "No forecast made" in r["limitations"][0]


def test_flat_demand_forecasts_flat_with_zero_error():
    r = forecast_series([50] * 20, 4)
    assert r["status"] == "ok"
    assert r["p50"] == [50, 50, 50, 50]
    assert r["wape"] == 0
    assert r["method"] == "naive"  # all models tie at 0, simplest wins


def test_seasonal_pattern_picks_seasonal_model():
    pattern = [10, 40, 10, 40]
    r = forecast_series(pattern * 6, 4, season=4)
    assert r["method"] == "seasonal_naive_4"
    assert r["p50"] == [10, 40, 10, 40]


def test_seasonal_model_skipped_without_two_seasons():
    r = forecast_series([10, 40] * 5, 2, season=8)
    assert all(b["model"] != "seasonal_naive_8" for b in r["backtest"])
    assert any("Seasonal model skipped" in x for x in r["limitations"])


def test_intervals_bracket_the_point_forecast_and_stay_non_negative():
    rng = np.random.default_rng(7)
    y = np.clip(rng.normal(30, 8, 60).round(), 0, None)
    r = forecast_series(y.tolist(), 6)
    for lo, mid, hi in zip(r["p10"], r["p50"], r["p90"]):
        assert 0 <= lo <= mid <= hi


def test_all_zero_demand_is_reported_not_hidden():
    r = forecast_series([0] * 12, 3)
    assert r["p50"] == [0, 0, 0]
    assert r["wape"] is None
    assert any("Accuracy undefined" in x for x in r["limitations"])


def test_backtest_only_uses_past_data():
    # A model that cheats can't: forecasts at origin t only see y[:t].
    y = np.arange(1, 13, dtype=float)
    scores = backtest(y, candidate_models(None), 1, 4)
    naive_score = next(s for s in scores if s.model == "naive")
    assert naive_score.origins == 8
    assert all(e == 1 for e in naive_score.errors)  # always one behind a +1 trend
    assert best(scores).model in {"holt_damped", "naive"}


def test_every_result_states_assumptions_and_version():
    r = forecast_series([3, 4, 5, 4, 3, 4, 5, 4, 3, 4], 2)
    assert r["assumptions"] and r["model_version"].startswith("baselines-")
