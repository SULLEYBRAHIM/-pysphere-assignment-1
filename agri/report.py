"""PDF reports: one soil test, one field, or the whole farm.

Uses fpdf2 with the built-in Helvetica font, so no font files are needed.
That font only covers Latin-1, so text passes through `clean()`, which
spells out symbols such as currency signs and subscripts.
"""

from __future__ import annotations

from datetime import date

import pandas as pd
from fpdf import FPDF

from . import __version__
from .crops import CROPS, rank_by_suitability
from .fertilizer import BAG_KG, HA_PER_ACRE, FertilizerPlan
from .soil import NUTRIENT_LIMITS, SoilReport, SoilSample, analyze

GREEN = (46, 125, 50)
DARK = (29, 43, 27)
GREY = (95, 111, 92)
LIGHT = (232, 241, 230)
LINE = (215, 227, 212)
STATUS = {
    "Low": (192, 57, 43), "Medium": (214, 137, 16), "High": (46, 125, 50),
    "Very low": (123, 36, 28),
}

CURRENCY_TEXT = {"GH₵": "GHS ", "₦": "NGN ", "₹": "INR ", "€": "EUR ", "£": "GBP ",
                 "KSh": "KSh ", "R": "R ", "$": "$"}

_REPLACE = {
    "GH₵": "GHS",  # before the bare ₵ below, or it becomes "GHGHS"
    "₂": "2", "₅": "5", "₀": "0", "–": "-", "—": "-", "’": "'", "‘": "'",
    "“": '"', "”": '"', "…": "...", "≥": ">=", "≤": "<=", "→": "->", "·": "-",
    "₵": "GHS", "₦": "NGN", "₹": "INR", "€": "EUR", "✕": "x",
}


def clean(text) -> str:
    s = str(text)
    for a, b in _REPLACE.items():
        s = s.replace(a, b)
    return s.encode("latin-1", "replace").decode("latin-1")


def _fmt(v) -> str:
    if isinstance(v, float):
        if pd.isna(v):
            return ""
        return f"{v:,.2f}".rstrip("0").rstrip(".") if abs(v) < 1000 else f"{v:,.0f}"
    if v is None or (not isinstance(v, str) and pd.isna(v)):
        return ""
    return str(v)


def money(value: float, currency: str) -> str:
    return f"{CURRENCY_TEXT.get(currency, currency + ' ')}{value:,.2f}"


class Report(FPDF):
    def __init__(self, title: str, subtitle: str = ""):
        super().__init__(format="A4")
        self.title_text = title
        self.subtitle = subtitle
        self.set_margins(15, 15, 15)
        self.set_auto_page_break(True, margin=18)
        self.set_title(clean(title))
        self.set_creator(f"AgriSoil {__version__}")
        self.alias_nb_pages()
        self.add_page()

    # Page furniture
    def header(self):
        self.set_fill_color(*GREEN)
        self.rect(0, 0, self.w, 24, "F")
        self.set_xy(15, 6)
        self.set_text_color(255, 255, 255)
        self.set_font("Helvetica", "B", 16)
        self.cell(0, 7, clean(self.title_text))
        self.set_xy(15, 14)
        self.set_font("Helvetica", "", 9)
        self.cell(0, 5, clean(self.subtitle))
        self.set_xy(-60, 6)
        self.set_font("Helvetica", "B", 11)
        self.cell(45, 7, "AgriSoil", align="R")
        self.set_text_color(*DARK)
        self.set_y(30)

    def footer(self):
        self.set_y(-12)
        self.set_draw_color(*LINE)
        self.line(15, self.get_y() - 1, self.w - 15, self.get_y() - 1)
        self.set_font("Helvetica", "", 7.5)
        self.set_text_color(*GREY)
        self.cell(0, 5, clean(f"Generated {date.today():%d %b %Y} by AgriSoil {__version__}. "
                              "Guide values only; confirm with your local extension office."))
        self.cell(0, 5, f"Page {self.page_no()} of {{nb}}", align="R")
        self.set_text_color(*DARK)

    # Building blocks
    @property
    def body_w(self) -> float:
        return self.w - self.l_margin - self.r_margin

    def need(self, height: float) -> None:
        """Start a new page if `height` mm won't fit."""
        if self.get_y() + height > self.h - self.b_margin:
            self.add_page()

    def h2(self, text: str, keep: float = 40) -> None:
        """Section heading; moves to a new page unless `keep` mm fit below it."""
        self.need(keep)
        self.ln(3)
        self.set_font("Helvetica", "B", 12.5)
        self.set_text_color(*GREEN)
        self.cell(0, 7, clean(text), new_x="LMARGIN", new_y="NEXT")
        self.set_draw_color(*GREEN)
        self.set_line_width(0.4)
        self.line(self.l_margin, self.get_y(), self.l_margin + 25, self.get_y())
        self.set_line_width(0.2)
        self.ln(2.5)
        self.set_text_color(*DARK)

    def para(self, text: str, size: float = 9.5, color=DARK, style: str = "") -> None:
        self.set_font("Helvetica", style, size)
        self.set_text_color(*color)
        self.multi_cell(0, size * 0.5, clean(text), new_x="LMARGIN", new_y="NEXT")
        self.set_text_color(*DARK)

    def bullet(self, text: str) -> None:
        self.need(10)
        self.set_font("Helvetica", "", 9.5)
        y = self.get_y()
        self.set_fill_color(*GREEN)
        self.rect(self.l_margin + 1, y + 1.6, 1.6, 1.6, "F")
        self.set_x(self.l_margin + 5)
        self.multi_cell(self.body_w - 5, 4.8, clean(text), new_x="LMARGIN", new_y="NEXT")
        self.ln(1)

    def kv_row(self, items: list[tuple[str, str]]) -> None:
        """A row of boxed label/value pairs."""
        self.need(18)
        gap = 3
        w = (self.body_w - gap * (len(items) - 1)) / len(items)
        y = self.get_y()
        for i, (label, value) in enumerate(items):
            x = self.l_margin + i * (w + gap)
            self.set_draw_color(*LINE)
            self.set_fill_color(255, 255, 255)
            self.rect(x, y, w, 15, "DF")
            self.set_xy(x + 3, y + 2)
            self.set_font("Helvetica", "", 7.5)
            self.set_text_color(*GREY)
            self.cell(w - 6, 4, clean(label))
            self.set_xy(x + 3, y + 7)
            self.set_font("Helvetica", "B", 11.5)
            self.set_text_color(*DARK)
            self.cell(w - 6, 6, clean(value))
        self.set_y(y + 18)

    def pill(self, x: float, y: float, text: str, h: float = 5) -> float:
        color = STATUS.get(text, GREY)
        self.set_font("Helvetica", "B", 7.5)
        w = self.get_string_width(clean(text)) + 5
        self.set_fill_color(*color)
        self.rect(x, y, w, h, "F", round_corners=True, corner_radius=1.5)
        self.set_text_color(255, 255, 255)
        self.set_xy(x, y)
        self.cell(w, h, clean(text), align="C")
        self.set_text_color(*DARK)
        return w

    def table(self, df: pd.DataFrame, widths: list[float] | None = None,
              aligns: list[str] | None = None, status_col: str | None = None,
              font_size: float = 8.5) -> None:
        cols = list(df.columns)
        if widths is None:
            widths = [self.body_w / len(cols)] * len(cols)
        else:
            scale = self.body_w / sum(widths)
            widths = [w * scale for w in widths]
        if aligns is None:
            aligns = ["R" if pd.api.types.is_numeric_dtype(df[c]) else "L" for c in cols]
        row_h = font_size * 0.62

        def head():
            self.set_font("Helvetica", "B", font_size)
            self.set_fill_color(*LIGHT)
            self.set_draw_color(*LINE)
            y = self.get_y()
            self.rect(self.l_margin, y, sum(widths), row_h + 1.5, "F")
            x = self.l_margin
            for c, w, a in zip(cols, widths, aligns):
                self.set_xy(x + 1, y)
                self.cell(w - 2, row_h + 1.5, clean(c), align=a)
                x += w
            self.set_xy(self.l_margin, y + row_h + 1.5)

        self.need(row_h * 3 + 4)
        head()
        self.set_font("Helvetica", "", font_size)
        line_h = row_h
        for _, r in df.iterrows():
            texts = [clean(_fmt(r[c])) for c in cols]
            # Wrap long text: the row is as tall as its tallest cell.
            n_lines = [
                len(self.multi_cell(w - 2, line_h, t, dry_run=True, output="LINES")) or 1
                for t, w in zip(texts, widths)
            ]
            h = max(n_lines) * line_h + 1
            if self.get_y() + h > self.h - self.b_margin:
                self.add_page()
                head()
                self.set_font("Helvetica", "", font_size)
            y = self.get_y()
            x = self.l_margin
            for c, t, w, a, n in zip(cols, texts, widths, aligns, n_lines):
                if status_col and c == status_col and t in STATUS:
                    self.set_text_color(*STATUS[t])
                    self.set_font("Helvetica", "B", font_size)
                self.set_xy(x + 1, y + 0.5)
                self.multi_cell(w - 2, line_h, t, align=a)
                self.set_text_color(*DARK)
                self.set_font("Helvetica", "", font_size)
                x += w
            self.set_draw_color(*LINE)
            self.line(self.l_margin, y + h, self.l_margin + sum(widths), y + h)
            self.set_xy(self.l_margin, y + h)
        self.ln(2)

    def hbar_chart(self, rows: list[tuple[str, float, tuple[int, int, int], str]],
                   max_value: float, label_w: float = 38, bar_h: float = 5.5) -> None:
        """Horizontal bars: (label, value, color, text at bar end)."""
        self.need(len(rows) * (bar_h + 2.5) + 4)
        track = self.body_w - label_w - 18
        for label, value, color, end_text in rows:
            y = self.get_y()
            self.set_font("Helvetica", "", 8.5)
            self.set_xy(self.l_margin, y)
            self.cell(label_w, bar_h, clean(label))
            x0 = self.l_margin + label_w
            self.set_fill_color(242, 245, 241)
            self.rect(x0, y, track, bar_h, "F")
            w = max(0.0, min(1.0, value / max_value if max_value else 0)) * track
            if w > 0:
                self.set_fill_color(*color)
                self.rect(x0, y, w, bar_h, "F")
            self.set_xy(x0 + track + 2, y)
            self.set_font("Helvetica", "B", 8.5)
            self.cell(16, bar_h, clean(end_text))
            self.set_y(y + bar_h + 2.5)
        self.ln(1)

    def index_gauge(self, index: float, fclass: str) -> None:
        """A banded 0-100 scale with a marker, plus the big number."""
        self.need(30)
        y = self.get_y()
        self.set_font("Helvetica", "B", 30)
        self.set_text_color(*STATUS.get(fclass, DARK))
        self.set_xy(self.l_margin, y)
        self.cell(40, 14, f"{index:.0f}")
        self.set_font("Helvetica", "", 9)
        self.set_text_color(*GREY)
        self.set_xy(self.l_margin, y + 14)
        self.cell(40, 5, "fertility index / 100")
        self.pill(self.l_margin, y + 20, fclass)

        x0, w, top = self.l_margin + 48, self.body_w - 48, y + 6
        bands = [(0, 40, (242, 184, 176)), (40, 60, (248, 215, 168)),
                 (60, 80, (217, 236, 201)), (80, 100, (165, 214, 167))]
        for lo, hi, col in bands:
            self.set_fill_color(*col)
            self.rect(x0 + w * lo / 100, top, w * (hi - lo) / 100, 7, "F")
        self.set_font("Helvetica", "", 7.5)
        self.set_text_color(*GREY)
        for lo, label in [(0, "Very low"), (40, "Low"), (60, "Medium"), (80, "High")]:
            self.set_xy(x0 + w * lo / 100 + 1, top + 8)
            self.cell(20, 4, label)
        mx = x0 + w * max(0, min(100, index)) / 100
        self.set_fill_color(*DARK)
        self.rect(mx - 0.6, top - 2.5, 1.2, 12, "F")
        self.set_text_color(*DARK)
        self.set_y(y + 28)


# ------------------------------------------------------------------ sections
def _soil_section(pdf: Report, sample: SoilSample, rep: SoilReport) -> None:
    pdf.h2("Soil fertility")
    pdf.index_gauge(rep.fertility_index, rep.fertility_class)
    pdf.kv_row([
        ("pH", f"{sample.ph:.1f}  ({rep.ph_class})"),
        ("Salinity (EC)", f"{sample.ec:.2f} dS/m  ({rep.ec_class})"),
        ("Moisture", f"{sample.moisture:.0f}%" if sample.moisture is not None else "not measured"),
    ])

    rows = []
    for n in rep.nutrients:
        lo, hi = NUTRIENT_LIMITS[n.key]
        rows.append({"Nutrient": n.name, "Result": round(n.value, 2), "Unit": n.unit,
                     "Medium range": f"{lo:g} - {hi:g}", "Status": n.status})
    pdf.table(pd.DataFrame(rows), widths=[40, 22, 18, 30, 20],
              aligns=["L", "R", "L", "L", "L"], status_col="Status")
    pdf.hbar_chart([(n.name, n.score, STATUS[n.status], f"{n.score:.0f}") for n in rep.nutrients]
                   + [("pH", rep.ph_score, GREEN if rep.ph_score >= 80 else STATUS["Medium"] if rep.ph_score >= 50 else STATUS["Low"], f"{rep.ph_score:.0f}"),
                      ("Salinity (EC)", rep.ec_score, GREEN if rep.ec_score >= 80 else STATUS["Low"], f"{rep.ec_score:.0f}")],
                   max_value=100)
    pdf.para("Scores out of 100. A nutrient scores 60 at the Low/Medium line and 100 at the top of Medium.",
             size=8, color=GREY)

    if sample.micros:
        pdf.h2("Micronutrients")
        from .soil import MICRO_LIMITS
        mrows = [{"Element": el, "Result (mg/kg)": v, "Critical limit": MICRO_LIMITS[el],
                  "Status": "Low" if el in rep.micro_deficits else "High"}
                 for el, v in sample.micros.items()]
        df = pd.DataFrame(mrows)
        df["Status"] = df["Status"].replace({"High": "Sufficient"})
        pdf.table(df, widths=[25, 30, 30, 30], status_col="Status")

    pdf.h2("Recommendations")
    for tip in rep.advice:
        pdf.bullet(tip)


def _crop_section(pdf: Report, sample: SoilSample, climate: dict | None, top_n: int = 6) -> None:
    pdf.h2("Crops that fit this soil")
    values = {"N": sample.nitrogen, "P": sample.phosphorus, "K": sample.potassium, "pH": sample.ph}
    if climate:
        values.update(climate)
        pdf.para(f"Using climate: {climate.get('temperature', '-')} C average, "
                 f"{climate.get('humidity', '-')}% humidity, {climate.get('rainfall', '-')} mm season rainfall.",
                 size=8.5, color=GREY)
    else:
        pdf.para("Based on soil values only (N, P, K, pH). Climate was not included.", size=8.5, color=GREY)
    pdf.ln(1)
    ranked = rank_by_suitability(values)[:top_n]
    df = pd.DataFrame([{
        "Crop": c, "Fit %": f"{s:.0f}",
        "Season": CROPS[c].season,
        "Outside range": "; ".join(m) if m else "all in range",
    } for c, s, m in ranked])
    pdf.table(df, widths=[22, 12, 22, 74], aligns=["L", "R", "L", "L"], font_size=8)


def _fertilizer_section(pdf: Report, plan: FertilizerPlan, area_unit: str,
                        prices: dict | None, currency: str) -> None:
    pdf.h2(f"Fertilizer plan: {plan.crop}")
    area = plan.area_ha if area_unit == "ha" else plan.area_ha / HA_PER_ACRE
    std = CROPS[plan.crop].dose
    pdf.kv_row([
        ("Area", f"{area:g} {area_unit}"),
        ("Standard dose N-P2O5-K2O", f"{std[0]:g}-{std[1]:g}-{std[2]:g} kg/ha"),
        ("Adjusted for this soil", f"{plan.need['N']:g}-{plan.need['P2O5']:g}-{plan.need['K2O']:g} kg/ha"),
    ])
    rows, total = [], 0.0
    for prod, kg in plan.products.items():
        bags = kg / BAG_KG
        buy = int(-(-bags // 1))
        row = {"Product": prod, "Total kg": round(kg, 1), "50 kg bags": round(bags, 1), "Bags to buy": buy}
        if prices:
            cost = buy * prices.get(prod, 0)
            total += cost
            row["Cost"] = money(cost, currency)
        rows.append(row)
    pdf.table(pd.DataFrame(rows), aligns=["L", "R", "R", "R"] + (["R"] if prices else []))
    if prices:
        pdf.set_font("Helvetica", "B", 10)
        pdf.cell(0, 6, clean(f"Estimated cost: {money(total, currency)}"), align="R",
                 new_x="LMARGIN", new_y="NEXT")
    pdf.ln(1)
    pdf.set_font("Helvetica", "B", 9.5)
    pdf.cell(0, 6, "When to apply", new_x="LMARGIN", new_y="NEXT")
    for when, what in plan.schedule:
        pdf.bullet(f"{when}: {what}")


# ------------------------------------------------------------------ reports
def soil_report_pdf(
    sample: SoilSample,
    report: SoilReport | None = None,
    *,
    farm_name: str = "",
    field_name: str = "",
    test_date=None,
    source: str = "",
    plan: FertilizerPlan | None = None,
    prices: dict | None = None,
    currency: str = "$",
    area_unit: str = "ha",
    climate: dict | None = None,
) -> bytes:
    report = report or analyze(sample)
    bits = [b for b in [farm_name, field_name,
                        f"tested {pd.to_datetime(test_date):%d %b %Y}" if test_date else "", source] if b]
    pdf = Report("Soil test report", " | ".join(bits) or "Single sample")
    _soil_section(pdf, sample, report)
    if plan is not None:
        _fertilizer_section(pdf, plan, area_unit, prices, currency)
    _crop_section(pdf, sample, climate)
    return bytes(pdf.output())


def field_report_pdf(db, field_id: int, *, farm_name: str = "", currency: str = "$",
                     area_unit: str = "ha") -> bytes:
    fields = db.fields()
    f = fields[fields.id == field_id].iloc[0]
    tests = db.soil_tests(field_id)
    area = f.area_ha if area_unit == "ha" else f.area_ha / HA_PER_ACRE

    pdf = Report(f"Field report: {f['name']}", " | ".join(b for b in [farm_name, f.soil_type or ""] if b))
    pdf.kv_row([
        ("Area", f"{area:.2f} {area_unit}"),
        ("Soil type", f.soil_type or "-"),
        ("Soil tests", str(len(tests))),
        ("Location", f"{f.latitude:.4f}, {f.longitude:.4f}" if pd.notna(f.latitude) else "-"),
    ])

    if tests.empty:
        pdf.para("No soil tests saved for this field yet.")
    else:
        last = tests.iloc[-1]
        sample = SoilSample(last.nitrogen, last.phosphorus, last.potassium, last.ph,
                            last.organic_carbon, last.ec, last.moisture)
        pdf.para(f"Latest test: {pd.to_datetime(last.test_date):%d %b %Y} ({last.source or 'source not recorded'}).",
                 size=9, color=GREY)
        _soil_section(pdf, sample, analyze(sample))

        if len(tests) > 1:
            pdf.h2("Soil test history")
            hist = tests[["test_date", "nitrogen", "phosphorus", "potassium", "ph",
                          "organic_carbon", "ec", "fertility_index", "fertility_class"]].copy()
            hist["test_date"] = pd.to_datetime(hist.test_date).dt.strftime("%Y-%m-%d")
            hist.columns = ["Date", "N", "P", "K", "pH", "OC %", "EC", "Index", "Class"]
            pdf.table(hist, widths=[22, 13, 11, 13, 10, 11, 10, 12, 15], status_col="Class")
            first, lastrow = tests.iloc[0], tests.iloc[-1]
            change = lastrow.fertility_index - first.fertility_index
            pdf.para(f"Fertility index went from {first.fertility_index:.0f} to {lastrow.fertility_index:.0f} "
                     f"({change:+.0f}) between {first.test_date} and {lastrow.test_date}.", size=9)
        _crop_section(pdf, sample, None, top_n=5)

    _harvest_sections(pdf, db, currency, field_name=f["name"])
    return bytes(pdf.output())


def farm_report_pdf(db, *, farm_name: str = "", currency: str = "$", area_unit: str = "ha") -> bytes:
    fields = db.fields()
    tests = db.soil_tests()
    harvests = db.harvests()
    proc = db.processing()
    sales = db.sales()

    pdf = Report("Farm report", farm_name or "All fields")
    total_area = fields.area_ha.sum() if not fields.empty else 0
    if area_unit == "acre":
        total_area /= HA_PER_ACRE
    latest = tests.sort_values("test_date").groupby("field").tail(1) if not tests.empty else tests
    loss = (proc.loss_kg.sum() / proc.input_kg.sum() * 100) if not proc.empty and proc.input_kg.sum() else 0

    pdf.h2("Summary")
    pdf.kv_row([
        ("Fields", f"{len(fields)} ({total_area:.1f} {area_unit})"),
        ("Avg fertility index", f"{latest.fertility_index.mean():.0f}" if not latest.empty else "-"),
        ("Harvested", f"{harvests.quantity_kg.sum() / 1000:,.1f} t" if not harvests.empty else "0 t"),
    ])
    pdf.kv_row([
        ("Processing loss", f"{loss:.1f}%"),
        ("Sold", f"{sales.quantity_kg.sum() / 1000:,.1f} t" if not sales.empty else "0 t"),
        ("Revenue", money(sales.revenue.sum() if not sales.empty else 0, currency)),
    ])

    if fields.empty:
        pdf.para("No fields recorded yet.")
        return bytes(pdf.output())

    pdf.h2("Soil fertility by field")
    if latest.empty:
        pdf.para("No soil tests saved yet.")
    else:
        pdf.hbar_chart([(r.field, r.fertility_index, STATUS.get(r.fertility_class, GREY),
                         f"{r.fertility_index:.0f}") for r in latest.itertuples()], max_value=100)
        rows = []
        for r in latest.itertuples():
            rep = analyze(SoilSample(r.nitrogen, r.phosphorus, r.potassium, r.ph, r.organic_carbon, r.ec, r.moisture))
            area = fields[fields.name == r.field].area_ha.iloc[0]
            rows.append({
                "Field": r.field,
                f"Area ({area_unit})": round(area if area_unit == "ha" else area / HA_PER_ACRE, 2),
                "Tested": r.test_date, "N": rep.status_of("N"), "P": rep.status_of("P"),
                "K": rep.status_of("K"), "pH": f"{r.ph:.1f}", "Index": round(r.fertility_index),
            })
        df = pd.DataFrame(rows)
        pdf.table(df, widths=[26, 16, 20, 14, 14, 14, 10, 12])

        pdf.h2("What each field needs")
        for r in latest.itertuples():
            rep = analyze(SoilSample(r.nitrogen, r.phosphorus, r.potassium, r.ph, r.organic_carbon, r.ec, r.moisture))
            pdf.need(14)
            pdf.set_font("Helvetica", "B", 10)
            pdf.cell(0, 6, clean(r.field), new_x="LMARGIN", new_y="NEXT")
            for tip in rep.advice[:4]:
                pdf.bullet(tip)

    untested = sorted(set(fields.name) - set(latest.field if not latest.empty else []))
    if untested:
        pdf.para("Not yet tested: " + ", ".join(untested), size=9, color=GREY)

    _harvest_sections(pdf, db, currency)
    return bytes(pdf.output())


def _harvest_sections(pdf: Report, db, currency: str, field_name: str | None = None) -> None:
    harvests, proc, sales, stock = db.harvests(), db.processing(), db.sales(), db.stock()
    if field_name is not None:
        harvests = harvests[harvests.field == field_name]
        proc = proc[proc.field == field_name]
        sales = sales[sales.field == field_name]
        stock = stock[stock.field == field_name]

    pdf.h2("Harvests")
    if harvests.empty:
        pdf.para("No harvests recorded.")
        return
    h = harvests[["harvest_date", "field", "crop", "quantity_kg", "yield_kg_ha", "grade"]].copy()
    h.columns = ["Date", "Field", "Crop", "Quantity (kg)", "Yield (kg/ha)", "Grade"]
    pdf.table(h, widths=[20, 26, 20, 22, 22, 12])

    pdf.h2("Processing")
    if proc.empty:
        pdf.para("No processing steps recorded.")
    else:
        stage = proc.groupby("stage", as_index=False)[["input_kg", "loss_kg"]].sum()
        stage["pct"] = stage.loss_kg / stage.input_kg * 100
        worst = max(stage.pct.max(), 1)
        pdf.para("Weight lost at each stage (% of what went in):", size=9, color=GREY)
        pdf.ln(1)
        pdf.hbar_chart([(r.stage, r.pct, (141, 110, 99), f"{r.pct:.1f}%") for r in stage.sort_values("pct", ascending=False).itertuples()],
                       max_value=worst * 1.1)
        p = proc[["process_date", "crop", "field", "stage", "input_kg", "output_kg", "loss_pct", "moisture_pct"]].copy()
        p.columns = ["Date", "Crop", "Field", "Stage", "In (kg)", "Out (kg)", "Loss %", "Moisture %"]
        pdf.table(p, widths=[19, 15, 20, 26, 15, 15, 12, 15], font_size=8)

    pdf.h2("Sales")
    if sales.empty:
        pdf.para("No sales recorded.")
    else:
        s = sales[["sale_date", "crop", "field", "buyer", "quantity_kg", "price_per_kg", "revenue"]].copy()
        s["price_per_kg"] = s.price_per_kg.map(lambda v: money(v, currency))
        s["revenue"] = s.revenue.map(lambda v: money(v, currency))
        s.columns = ["Date", "Crop", "Field", "Buyer", "Qty (kg)", "Price/kg", "Revenue"]
        pdf.table(s, widths=[19, 15, 20, 24, 15, 16, 20], aligns=["L", "L", "L", "L", "R", "R", "R"])
        by_crop = sales.groupby("crop").revenue.sum().sort_values(ascending=False)
        pdf.hbar_chart([(c, v, GREEN, money(v, currency)) for c, v in by_crop.items()],
                       max_value=by_crop.max() * 1.15, label_w=30)

    pdf.h2("Stock")
    st_ = stock[["crop", "field", "harvest_date", "quantity_kg", "loss_kg", "sold_kg", "remaining_kg"]].copy()
    st_.columns = ["Crop", "Field", "Harvested", "Harvest (kg)", "Lost (kg)", "Sold (kg)", "Left (kg)"]
    pdf.table(st_, widths=[16, 22, 20, 18, 16, 16, 16])
