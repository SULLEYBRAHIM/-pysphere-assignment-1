"""Weather from Open-Meteo (free, no API key)."""

from __future__ import annotations

import pandas as pd
import requests

FORECAST_URL = "https://api.open-meteo.com/v1/forecast"


def fetch_forecast(lat: float, lon: float, days: int = 7) -> pd.DataFrame:
    params = {
        "latitude": lat,
        "longitude": lon,
        "daily": "temperature_2m_max,temperature_2m_min,precipitation_sum,relative_humidity_2m_mean",
        "forecast_days": days,
        "timezone": "auto",
    }
    r = requests.get(FORECAST_URL, params=params, timeout=10)
    r.raise_for_status()
    daily = r.json()["daily"]
    return pd.DataFrame({
        "date": pd.to_datetime(daily["time"]),
        "temp_max": daily["temperature_2m_max"],
        "temp_min": daily["temperature_2m_min"],
        "rain_mm": daily["precipitation_sum"],
        "humidity": daily.get("relative_humidity_2m_mean", [None] * len(daily["time"])),
    })


def field_advice(df: pd.DataFrame) -> list[str]:
    tips = []
    rain_next3 = df["rain_mm"].head(3).sum()
    if rain_next3 > 25:
        tips.append(f"{rain_next3:.0f} mm of rain expected in 3 days: hold off on urea and spraying, since heavy rain washes them away.")
    elif rain_next3 < 2:
        tips.append("Little rain in the next 3 days: irrigate after applying fertilizer so it reaches the roots.")
    else:
        tips.append("Light rain coming: a good window for top-dressing urea.")
    if df["temp_max"].max() > 35:
        tips.append("Hot days ahead (above 35 C): irrigate early morning or evening, and dry harvested grain in shade-then-sun to avoid cracking.")
    if df["rain_mm"].head(5).sum() < 5:
        tips.append("A dry spell is good for sun-drying harvested grain down to 12-14% moisture before storage.")
    return tips
