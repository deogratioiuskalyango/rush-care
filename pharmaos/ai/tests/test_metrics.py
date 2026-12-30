from pharmaos_ai.metrics import bias, wape


def test_wape_is_total_absolute_error_over_total_actual():
    assert wape([10, 20, 30], [12, 18, 30]) == 4 / 60


def test_wape_and_bias_undefined_when_no_demand():
    assert wape([0, 0], [1, 2]) is None
    assert bias([0, 0], [1, 2]) is None


def test_bias_sign_shows_over_forecasting():
    assert bias([10, 10], [12, 12]) == 0.2
    assert bias([10, 10], [8, 8]) == -0.2
