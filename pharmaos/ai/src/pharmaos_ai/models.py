"""Baseline forecasting models.

Small, explainable models first: with sparse pharmacy sales data they are hard to beat,
and every forecast must be explainable to the planner who approves it.
All functions take a 1-D history of non-negative demand and return `h` future values.
"""
from __future__ import annotations

from dataclasses import dataclass
from typing import Callable

import numpy as np


def as_history(values) -> np.ndarray:
    y = np.asarray(values, dtype=float)
    if y.ndim != 1 or y.size == 0:
        raise ValueError("history must be a non-empty 1-D sequence")
    if not np.all(np.isfinite(y)) or (y < 0).any():
        raise ValueError("history must be finite and non-negative")
    return y


def naive(y: np.ndarray, h: int) -> np.ndarray:
    return np.full(h, y[-1])


def seasonal_naive(y: np.ndarray, h: int, season: int) -> np.ndarray:
    if season < 1 or y.size < season:
        raise ValueError("not enough history for the season length")
    last = y[-season:]
    return np.array([last[i % season] for i in range(h)], dtype=float)


def moving_average(y: np.ndarray, h: int, window: int) -> np.ndarray:
    if window < 1 or y.size < window:
        raise ValueError("not enough history for the window")
    return np.full(h, y[-window:].mean())


def holt_damped(y: np.ndarray, h: int, alpha: float = 0.3, beta: float = 0.1, phi: float = 0.9) -> np.ndarray:
    """Holt's linear method with a damped trend, clipped at zero (demand can't be negative)."""
    level = y[0]
    trend = y[1] - y[0] if y.size > 1 else 0.0
    for t in range(1, y.size):
        prev = level
        level = alpha * y[t] + (1 - alpha) * (level + phi * trend)
        trend = beta * (level - prev) + (1 - beta) * phi * trend
    steps = np.cumsum(phi ** np.arange(1, h + 1))
    return np.clip(level + steps * trend, 0, None)


@dataclass(frozen=True)
class Model:
    name: str
    min_history: int
    fn: Callable[[np.ndarray, int], np.ndarray]


def candidate_models(season: int | None) -> list[Model]:
    """Models in order of simplicity; ties in accuracy go to the simpler one."""
    models = [
        Model("naive", 1, naive),
        Model("moving_average_4", 4, lambda y, h: moving_average(y, h, 4)),
        Model("holt_damped", 2, holt_damped),
    ]
    if season and season > 1:
        models.insert(1, Model(f"seasonal_naive_{season}", season, lambda y, h: seasonal_naive(y, h, season)))
    return models
