import pytest
from fastapi.testclient import TestClient

from pharmaos_ai.app import app

client = TestClient(app)
BODY = {"horizon": 2, "series": [{"key": "p1:kampala", "values": [5, 6, 5, 6, 5, 6, 5, 6, 5, 6]}]}


@pytest.fixture
def token(monkeypatch):
    monkeypatch.setenv("PHARMAOS_AI_TOKEN", "test-token")
    return {"Authorization": "Bearer test-token"}


def test_health_is_open():
    assert client.get("/health").json()["status"] == "ok"


def test_forecast_needs_the_service_token(token):
    assert client.post("/v1/forecast", json=BODY).status_code == 401
    assert client.post("/v1/forecast", json=BODY, headers={"Authorization": "Bearer nope"}).status_code == 401


def test_forecast_refuses_when_token_not_configured(monkeypatch):
    monkeypatch.delenv("PHARMAOS_AI_TOKEN", raising=False)
    assert client.post("/v1/forecast", json=BODY, headers={"Authorization": "Bearer "}).status_code == 503


def test_forecast_returns_one_result_per_series(token):
    r = client.post("/v1/forecast", json=BODY, headers=token)
    assert r.status_code == 200
    res = r.json()["results"]
    assert res[0]["key"] == "p1:kampala" and res[0]["status"] == "ok" and len(res[0]["p50"]) == 2


def test_negative_quantities_rejected(token):
    bad = {"horizon": 1, "series": [{"key": "x", "values": [1, -2, 3]}]}
    assert client.post("/v1/forecast", json=bad, headers=token).status_code == 422


def test_horizon_bounds(token):
    assert client.post("/v1/forecast", json={**BODY, "horizon": 0}, headers=token).status_code == 422
