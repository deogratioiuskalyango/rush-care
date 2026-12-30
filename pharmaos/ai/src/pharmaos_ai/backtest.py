"""Rolling-origin backtest: fit on history up to each origin, forecast ahead, score against what happened."""
from __future__ import annotations

from dataclasses import dataclass, field

import numpy as np

from .metrics import bias, wape
from .models import Model


@dataclass
class Score:
    model: str
    wape: float | None
    bias: float | None
    origins: int
    errors: list[float] = field(default_factory=list)  # actual - forecast, used for intervals


def backtest(y: np.ndarray, models: list[Model], horizon: int, min_train: int) -> list[Score]:
    scores = []
    for m in models:
        actuals, forecasts, errors, origins = [], [], [], 0
        start = max(min_train, m.min_history)
        for t in range(start, y.size - horizon + 1):
            f = m.fn(y[:t], horizon)
            a = y[t : t + horizon]
            actuals.extend(a)
            forecasts.extend(f)
            errors.extend(a - f)
            origins += 1
        if origins == 0:
            continue
        scores.append(Score(m.name, wape(actuals, forecasts), bias(actuals, forecasts), origins, errors))
    return scores


def best(scores: list[Score]) -> Score | None:
    """Lowest WAPE wins; scores are in simplicity order so min() keeps the simpler model on a tie."""
    rated = [s for s in scores if s.wape is not None]
    if rated:
        return min(rated, key=lambda s: s.wape)
    return scores[0] if scores else None
