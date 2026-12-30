"""HTTP API for PharmaOS Core. Internal network only; every call needs the service token."""
from __future__ import annotations

import hmac
import os

from fastapi import Depends, FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

from . import MODEL_VERSION
from .forecast import forecast_series

app = FastAPI(title="PharmaOS AI", version=MODEL_VERSION)


def require_service_token(authorization: str | None = Header(default=None)) -> None:
    expected = os.environ.get("PHARMAOS_AI_TOKEN", "")
    if not expected:
        raise HTTPException(503, "Service token is not configured")
    supplied = (authorization or "").removeprefix("Bearer ").strip()
    if not hmac.compare_digest(supplied.encode(), expected.encode()):
        raise HTTPException(401, "Invalid service token")


class Series(BaseModel):
    key: str = Field(min_length=1, max_length=200, description="Caller's id for the series, e.g. product_id:region")
    values: list[int] = Field(min_length=1, max_length=520)
    season_length: int | None = Field(default=None, ge=2, le=52)


class ForecastRequest(BaseModel):
    horizon: int = Field(ge=1, le=52)
    series: list[Series] = Field(min_length=1, max_length=500)


@app.get("/health")
def health() -> dict:
    return {"status": "ok", "model_version": MODEL_VERSION}


@app.post("/v1/forecast", dependencies=[Depends(require_service_token)])
def forecast(req: ForecastRequest) -> dict:
    results = []
    for s in req.series:
        if any(v < 0 for v in s.values):
            raise HTTPException(422, f"Series {s.key}: quantities can't be negative")
        results.append({"key": s.key, **forecast_series(s.values, req.horizon, s.season_length)})
    return {"model_version": MODEL_VERSION, "results": results}
