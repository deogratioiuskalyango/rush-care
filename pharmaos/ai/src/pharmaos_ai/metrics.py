"""Forecast accuracy metrics."""
from __future__ import annotations

import numpy as np


def wape(actual, forecast) -> float | None:
    """Weighted absolute percentage error: sum|a - f| / sum(a).

    Undefined (None) when total actual demand is zero: there is nothing to be a percentage of.
    """
    a = np.asarray(actual, dtype=float)
    f = np.asarray(forecast, dtype=float)
    total = a.sum()
    if total == 0:
        return None
    return float(np.abs(a - f).sum() / total)


def bias(actual, forecast) -> float | None:
    """Signed bias: sum(f - a) / sum(a). Positive means over-forecasting."""
    a = np.asarray(actual, dtype=float)
    f = np.asarray(forecast, dtype=float)
    total = a.sum()
    if total == 0:
        return None
    return float((f - a).sum() / total)
