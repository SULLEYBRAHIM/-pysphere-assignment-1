"""SQLite storage for fields, soil tests, harvests, processing and sales."""

from __future__ import annotations

import os
import sqlite3
from contextlib import contextmanager
from pathlib import Path

import pandas as pd

DEFAULT_DB = Path(__file__).resolve().parent.parent / "data" / "farm.db"

SCHEMA = """
CREATE TABLE IF NOT EXISTS fields (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    area_ha REAL NOT NULL CHECK (area_ha > 0),
    soil_type TEXT,
    latitude REAL,
    longitude REAL,
    notes TEXT
);

CREATE TABLE IF NOT EXISTS soil_tests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    field_id INTEGER NOT NULL REFERENCES fields(id) ON DELETE CASCADE,
    test_date TEXT NOT NULL,
    nitrogen REAL, phosphorus REAL, potassium REAL,
    ph REAL, organic_carbon REAL, ec REAL, moisture REAL,
    fertility_index REAL,
    fertility_class TEXT,
    source TEXT
);

CREATE TABLE IF NOT EXISTS harvests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    field_id INTEGER NOT NULL REFERENCES fields(id) ON DELETE CASCADE,
    crop TEXT NOT NULL,
    harvest_date TEXT NOT NULL,
    quantity_kg REAL NOT NULL CHECK (quantity_kg >= 0),
    grade TEXT,
    notes TEXT
);

CREATE TABLE IF NOT EXISTS processing (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    harvest_id INTEGER NOT NULL REFERENCES harvests(id) ON DELETE CASCADE,
    stage TEXT NOT NULL,
    process_date TEXT NOT NULL,
    input_kg REAL NOT NULL CHECK (input_kg >= 0),
    output_kg REAL NOT NULL CHECK (output_kg >= 0),
    moisture_pct REAL,
    notes TEXT
);

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT
);

CREATE TABLE IF NOT EXISTS sales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    harvest_id INTEGER NOT NULL REFERENCES harvests(id) ON DELETE CASCADE,
    sale_date TEXT NOT NULL,
    quantity_kg REAL NOT NULL CHECK (quantity_kg >= 0),
    price_per_kg REAL NOT NULL CHECK (price_per_kg >= 0),
    buyer TEXT
);
"""

PROCESS_STAGES = ["Cleaning", "Sorting / grading", "Drying", "Threshing / shelling",
                  "Milling", "Packaging", "Storage", "Other"]


class FarmDB:
    def __init__(self, path: str | os.PathLike = DEFAULT_DB):
        self.path = str(path)
        if self.path != ":memory:":
            Path(self.path).parent.mkdir(parents=True, exist_ok=True)
        self._mem = sqlite3.connect(":memory:") if self.path == ":memory:" else None
        with self.conn() as c:
            c.executescript(SCHEMA)

    @contextmanager
    def conn(self):
        c = self._mem or sqlite3.connect(self.path)
        c.execute("PRAGMA foreign_keys = ON")
        try:
            yield c
            c.commit()
        finally:
            if self._mem is None:
                c.close()

    def _df(self, sql: str, params: tuple = ()) -> pd.DataFrame:
        with self.conn() as c:
            return pd.read_sql_query(sql, c, params=params)

    def _insert(self, sql: str, params: tuple) -> int:
        with self.conn() as c:
            return c.execute(sql, params).lastrowid

    def _delete(self, table: str, row_id: int) -> None:
        with self.conn() as c:
            c.execute(f"DELETE FROM {table} WHERE id = ?", (row_id,))

    # Settings
    def get_setting(self, key: str, default: str = "") -> str:
        with self.conn() as c:
            row = c.execute("SELECT value FROM settings WHERE key = ?", (key,)).fetchone()
        return row[0] if row else default

    def set_setting(self, key: str, value: str) -> None:
        with self.conn() as c:
            c.execute("INSERT INTO settings (key, value) VALUES (?, ?) "
                      "ON CONFLICT(key) DO UPDATE SET value = excluded.value", (key, value))

    # Fields
    def add_field(self, name, area_ha, soil_type="", latitude=None, longitude=None, notes=""):
        return self._insert(
            "INSERT INTO fields (name, area_ha, soil_type, latitude, longitude, notes) VALUES (?,?,?,?,?,?)",
            (name.strip(), area_ha, soil_type, latitude, longitude, notes),
        )

    def fields(self) -> pd.DataFrame:
        return self._df("SELECT * FROM fields ORDER BY name")

    def delete_field(self, field_id: int):
        self._delete("fields", field_id)

    # Soil tests
    def add_soil_test(self, field_id, test_date, sample, report, source="Manual"):
        return self._insert(
            """INSERT INTO soil_tests (field_id, test_date, nitrogen, phosphorus, potassium,
               ph, organic_carbon, ec, moisture, fertility_index, fertility_class, source)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?)""",
            (field_id, str(test_date), sample.nitrogen, sample.phosphorus, sample.potassium,
             sample.ph, sample.organic_carbon, sample.ec, sample.moisture,
             report.fertility_index, report.fertility_class, source),
        )

    def soil_tests(self, field_id: int | None = None) -> pd.DataFrame:
        sql = """SELECT s.*, f.name AS field FROM soil_tests s
                 JOIN fields f ON f.id = s.field_id"""
        if field_id is not None:
            return self._df(sql + " WHERE s.field_id = ? ORDER BY s.test_date", (field_id,))
        return self._df(sql + " ORDER BY s.test_date")

    def delete_soil_test(self, test_id: int):
        self._delete("soil_tests", test_id)

    # Harvests
    def add_harvest(self, field_id, crop, harvest_date, quantity_kg, grade="", notes=""):
        return self._insert(
            "INSERT INTO harvests (field_id, crop, harvest_date, quantity_kg, grade, notes) VALUES (?,?,?,?,?,?)",
            (field_id, crop, str(harvest_date), quantity_kg, grade, notes),
        )

    def harvests(self) -> pd.DataFrame:
        return self._df(
            """SELECT h.*, f.name AS field, f.area_ha,
                      ROUND(h.quantity_kg / f.area_ha, 1) AS yield_kg_ha
               FROM harvests h JOIN fields f ON f.id = h.field_id
               ORDER BY h.harvest_date DESC"""
        )

    def delete_harvest(self, harvest_id: int):
        self._delete("harvests", harvest_id)

    # Processing
    def add_processing(self, harvest_id, stage, process_date, input_kg, output_kg, moisture_pct=None, notes=""):
        return self._insert(
            """INSERT INTO processing (harvest_id, stage, process_date, input_kg, output_kg, moisture_pct, notes)
               VALUES (?,?,?,?,?,?,?)""",
            (harvest_id, stage, str(process_date), input_kg, output_kg, moisture_pct, notes),
        )

    def processing(self) -> pd.DataFrame:
        return self._df(
            """SELECT p.*, h.crop, f.name AS field,
                      p.input_kg - p.output_kg AS loss_kg,
                      CASE WHEN p.input_kg > 0
                           THEN ROUND(100.0 * (p.input_kg - p.output_kg) / p.input_kg, 1)
                           ELSE 0 END AS loss_pct
               FROM processing p
               JOIN harvests h ON h.id = p.harvest_id
               JOIN fields f ON f.id = h.field_id
               ORDER BY p.process_date DESC"""
        )

    def delete_processing(self, row_id: int):
        self._delete("processing", row_id)

    # Sales
    def add_sale(self, harvest_id, sale_date, quantity_kg, price_per_kg, buyer=""):
        return self._insert(
            "INSERT INTO sales (harvest_id, sale_date, quantity_kg, price_per_kg, buyer) VALUES (?,?,?,?,?)",
            (harvest_id, str(sale_date), quantity_kg, price_per_kg, buyer),
        )

    def sales(self) -> pd.DataFrame:
        return self._df(
            """SELECT s.*, h.crop, f.name AS field,
                      ROUND(s.quantity_kg * s.price_per_kg, 2) AS revenue
               FROM sales s
               JOIN harvests h ON h.id = s.harvest_id
               JOIN fields f ON f.id = h.field_id
               ORDER BY s.sale_date DESC"""
        )

    def delete_sale(self, row_id: int):
        self._delete("sales", row_id)

    # Summary
    def stock(self) -> pd.DataFrame:
        """Per harvest: harvested, processing loss, sold, and what is left."""
        return self._df(
            """SELECT h.id, h.crop, f.name AS field, h.harvest_date, h.quantity_kg,
                      COALESCE((SELECT SUM(input_kg - output_kg) FROM processing p WHERE p.harvest_id = h.id), 0) AS loss_kg,
                      COALESCE((SELECT SUM(quantity_kg) FROM sales s WHERE s.harvest_id = h.id), 0) AS sold_kg
               FROM harvests h JOIN fields f ON f.id = h.field_id
               ORDER BY h.harvest_date DESC"""
        ).assign(remaining_kg=lambda d: (d.quantity_kg - d.loss_kg - d.sold_kg).round(1))

    def load_demo(self) -> None:
        """Fill the database with a small sample farm for trying the app."""
        from datetime import date, timedelta

        from .soil import SoilSample, analyze

        if not self.fields().empty:
            return
        today = date.today()
        f1 = self.add_field("North plot", 2.5, "Loam", 7.95, -1.03, "Near the borehole")
        f2 = self.add_field("River field", 1.2, "Clay loam", 7.96, -1.02, "")
        f3 = self.add_field("Hill garden", 0.6, "Sandy loam", 7.94, -1.05, "Vegetables")

        tests = [
            (f1, 400, SoilSample(220, 8, 95, 5.4, 0.42, 0.3, 22)),
            (f1, 30, SoilSample(300, 14, 150, 6.1, 0.55, 0.3, 25)),
            (f2, 200, SoilSample(390, 22, 240, 6.8, 0.81, 0.6, 35)),
            (f2, 20, SoilSample(420, 26, 260, 6.9, 0.85, 0.5, 33)),
            (f3, 60, SoilSample(260, 18, 120, 7.8, 0.48, 1.4, 18)),
        ]
        for fid, days_ago, s in tests:
            self.add_soil_test(fid, today - timedelta(days=days_ago), s, analyze(s), "Demo data")

        h1 = self.add_harvest(f1, "Maize", today - timedelta(days=50), 7200, "A")
        h2 = self.add_harvest(f2, "Rice", today - timedelta(days=35), 4900, "A")
        h3 = self.add_harvest(f3, "Tomato", today - timedelta(days=12), 9100, "B")

        self.add_processing(h1, "Drying", today - timedelta(days=48), 7200, 6480, 13.5)
        self.add_processing(h1, "Threshing / shelling", today - timedelta(days=45), 6480, 6250, 13.0)
        self.add_processing(h2, "Drying", today - timedelta(days=33), 4900, 4310, 14.0)
        self.add_processing(h2, "Milling", today - timedelta(days=30), 4310, 2900, None, "Paddy to white rice")
        self.add_processing(h3, "Sorting / grading", today - timedelta(days=11), 9100, 8400, None, "Culls removed")

        self.add_sale(h1, today - timedelta(days=40), 4000, 0.32, "Grain co-op")
        self.add_sale(h2, today - timedelta(days=25), 2000, 0.85, "Town market")
        self.add_sale(h3, today - timedelta(days=10), 6000, 0.40, "Wholesaler")
