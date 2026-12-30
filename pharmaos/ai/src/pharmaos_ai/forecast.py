"""Forecast one demand series: backtest the candidates, pick the best, forecast with intervals."""
from __future__ import annotations

import numpy as np

from . import MODEL_VERSION
from .backtest import backtest, best
from .models import as_history, candidate_models

MIN_POINTS = 8          # fewer periods than this and we don't forecast at all
MIN_TRAIN = 4
MIN_ERRORS_FOR_INTERVAL = 10


def forecast_series(values, horizon: int, season: int | None = None) -> dict:
    if horizon < 1:
        raise ValueError("horizon must be at least 1")
    y = as_history(values)
    result = {
        "model_version": MODEL_VERSION,
        "horizon": horizon,
        "history_points": int(y.size),
        "assumptions": [
            "Periods are equal length and consecutive; missing periods were sent as 0.",
            "Recorded sales stand in for demand; stock-outs hide true demand.",
        ],
        "limitations": [],
    }
    if y.size < MIN_POINTS:
        result.update(status="insufficient_data", method=None, p10=None, p50=None, p90=None, backtest=[])
        result["limitations"].append(f"Needs at least {MIN_POINTS} periods of history; got {y.size}. No forecast made.")
        return result

    models = candidate_models(season if season and y.size >= 2 * season else None)
    if season and y.size < 2 * season:
        result["limitations"].append(f"Seasonal model skipped: needs {2 * season} periods, got {y.size}.")
    eval_h = min(horizon, y.size - MIN_TRAIN)
    scores = backtest(y, models, eval_h, MIN_TRAIN)
    chosen = best(scores)
    model = next(m for m in models if m.name == chosen.model)
    p50 = model.fn(y, horizon)

    p10 = p90 = None
    if len(chosen.errors) >= MIN_ERRORS_FOR_INTERVAL:
        e = np.asarray(chosen.errors)
        p10 = np.clip(p50 + np.quantile(e, 0.1), 0, None)
        p90 = np.clip(p50 + np.quantile(e, 0.9), 0, None)
        p10, p90 = np.minimum(p10, p50), np.maximum(p90, p50)
    else:
        result["limitations"].append("Too few backtest errors for an interval; only the point forecast is given.")
    if eval_h < horizon:
        result["limitations"].append(f"Accuracy measured {eval_h} periods ahead, shorter than the {horizon}-period horizon.")
    if chosen.wape is None:
        result["limitations"].append("Accuracy undefined: no demand in the backtest periods.")

    def r(a):
        return None if a is None else [round(float(v), 2) for v in a]

    result.update(
        status="ok",
        method=chosen.model,
        p10=r(p10),
        p50=r(p50),
        p90=r(p90),
        backtest=[{"model": s.model, "wape": s.wape, "bias": s.bias, "origins": s.origins} for s in scores],
        wape=chosen.wape,
        bias=chosen.bias,
        evaluation_horizon=eval_h,
    )
    return result
