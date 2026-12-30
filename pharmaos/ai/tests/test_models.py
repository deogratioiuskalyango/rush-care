import numpy as np
import pytest

from pharmaos_ai.models import as_history, holt_damped, moving_average, naive, seasonal_naive


def test_naive_repeats_last_value():
    assert naive(np.array([1.0, 5.0]), 3).tolist() == [5, 5, 5]


def test_seasonal_naive_repeats_last_season():
    y = np.array([1, 2, 3, 4, 10, 20, 30, 40], dtype=float)
    assert seasonal_naive(y, 6, 4).tolist() == [10, 20, 30, 40, 10, 20]


def test_moving_average_uses_last_window():
    assert moving_average(np.array([100, 1, 2, 3, 6], dtype=float), 2, 4).tolist() == [3, 3]


def test_holt_follows_a_trend_but_damps_it():
    y = np.arange(10, 110, 10, dtype=float)  # 10..100, rising 10 a period
    f = holt_damped(y, 5)
    assert f[0] > 90
    assert all(np.diff(f) > 0)
    assert np.diff(f)[-1] < np.diff(f)[0]  # damped: steps shrink


def test_holt_never_forecasts_negative_demand():
    y = np.array([100, 80, 60, 40, 20, 5], dtype=float)
    assert (holt_damped(y, 20) >= 0).all()


@pytest.mark.parametrize("bad", [[], [1, -1], [1, float("nan")], [[1, 2]]])
def test_history_is_validated(bad):
    with pytest.raises(ValueError):
        as_history(bad)


def test_models_refuse_short_history():
    with pytest.raises(ValueError):
        seasonal_naive(np.array([1.0, 2.0]), 1, 4)
    with pytest.raises(ValueError):
        moving_average(np.array([1.0]), 1, 4)
