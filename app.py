"""AgriSoil: soil fertility analysis and farm processing manager.

Run with:  streamlit run app.py
"""

from __future__ import annotations

import io
from datetime import date
from pathlib import Path

import pandas as pd
import plotly.express as px
import plotly.graph_objects as go
import streamlit as st

from agri import __version__
from agri import fertilizer as fert
from agri import model as crop_model
from agri import package as app_package
from agri import report as pdf_report
from agri import ui
from agri import upload
from agri.crops import CROPS, FEATURES, rank_by_suitability
from agri.db import PROCESS_STAGES, FarmDB
from agri.soil import (MICRO_LIMITS, NUTRIENT_LIMITS, SoilSample, analyze,
                       mg_kg_to_kg_ha)

st.set_page_config(
    page_title="AgriSoil",
    page_icon="🌱",
    layout="wide",
    initial_sidebar_state="expanded",
)

PAGES = {
    "Overview": ["Dashboard"],
    "Soil": ["Soil analysis", "Crop recommendation", "Fertilizer planner"],
    "Farm records": ["Fields & soil history", "Harvest & processing"],
    "Tools": ["Reports", "Weather", "Help"],
}
PAGE_LIST = [p for group in PAGES.values() for p in group]
PAGE_GROUP = {p: g for g, ps in PAGES.items() for p in ps}

CURRENCIES = ["$", "GH₵", "₦", "KSh", "₹", "€", "£", "R"]


@st.cache_resource
def get_db() -> FarmDB:
    return FarmDB()


@st.cache_resource
def get_model() -> dict:
    return crop_model.load_or_train()


db = get_db()

# ------------------------------------------------------------------ state
defaults = {
    "page": "Dashboard",
    "area_unit": "ha",
    "currency": "$",
    "nutrient_unit": "kg/ha",
}
for k, v in defaults.items():
    st.session_state.setdefault(k, v)
st.session_state.setdefault("farm_name", db.get_setting("farm_name", ""))


def save_farm_name() -> None:
    db.set_setting("farm_name", st.session_state.farm_name.strip())


def report_opts() -> dict:
    """Settings every PDF needs, read now so the download thread doesn't touch session state."""
    return {"farm_name": st.session_state.farm_name.strip(),
            "currency": st.session_state.currency,
            "area_unit": st.session_state.area_unit}


def slug(text: str) -> str:
    return "".join(ch if ch.isalnum() else "_" for ch in text.lower()).strip("_") or "report"


MANUAL_DIR = Path(__file__).resolve().parent / "docs" / "manual"
MANUAL_FILES = {
    "PDF": ("AgriSoil_User_Manual.pdf", "application/pdf"),
    "EPUB": ("AgriSoil_User_Manual.epub", "application/epub+zip"),
}


def manual_buttons(key: str, stacked: bool = False) -> None:
    """Download buttons for the user manual (PDF ebook and EPUB)."""
    available = {k: v for k, v in MANUAL_FILES.items() if (MANUAL_DIR / v[0]).exists()}
    if not available:
        st.caption("The manual hasn't been built. Run: python tools/build_manual.py")
        return
    cols = [st.container() for _ in available] if stacked else st.columns(len(available))
    for col, (kind, (name, mime)) in zip(cols, available.items()):
        path = MANUAL_DIR / name
        col.download_button(
            f"⬇ User manual ({kind})", data=lambda p=path: p.read_bytes(), file_name=name, mime=mime,
            key=f"{key}_{kind}", on_click="ignore", width="stretch",
            help="PDF for reading on screen or printing; EPUB for e-readers and phone ebook apps.",
        )


@st.cache_data(show_spinner="Packing AgriSoil...")
def _package_zip(version: str) -> bytes:
    return app_package.build_zip()


def app_download_button(key: str, **kw) -> None:
    """Download the whole program as a zip, ready to unpack and start on another computer."""
    name = app_package.package_name()
    st.download_button(
        f"⬇ Download AgriSoil ({name}.zip)", data=lambda: _package_zip(__version__),
        file_name=f"{name}.zip", mime="application/zip", key=key, on_click="ignore",
        help="The program, start files for Windows, macOS and Linux, and the manual. "
             "Your farm records are not included.", **kw,
    )


def farm_pdf_button(label: str = "Farm report (PDF)", key: str = "farm_pdf", **kw) -> None:
    opts = report_opts()
    st.download_button(
        label, data=lambda: pdf_report.farm_report_pdf(db, **opts),
        file_name=f"farm_report_{date.today():%Y%m%d}.pdf", mime="application/pdf",
        key=key, on_click="ignore", **kw,
    )


def field_pdf_button(field_id: int, field_name: str, key: str, **kw) -> None:
    opts = report_opts()
    st.download_button(
        f"Field report for {field_name} (PDF)",
        data=lambda: pdf_report.field_report_pdf(db, field_id, **opts),
        file_name=f"field_report_{slug(field_name)}_{date.today():%Y%m%d}.pdf",
        mime="application/pdf", key=key, on_click="ignore", **kw,
    )


def go_to(page: str) -> None:
    """Button callback: switch page and keep the section dropdown in step."""
    st.session_state.nav_group = PAGE_GROUP[page]
    st.session_state.page = page


# ------------------------------------------------------------------ sidebar
ui.inject_css()
ui.floating_menu_button()

with st.sidebar:
    st.markdown(
        '<div class="brand"><b>🌱 AgriSoil</b><span>v' + __version__ + "</span></div>",
        unsafe_allow_html=True,
    )
    ui.sidebar_close_button()
    st.write("")

    st.session_state.setdefault("nav_group", PAGE_GROUP[st.session_state.page])
    group = st.selectbox("Section", list(PAGES), key="nav_group")
    if st.session_state.page not in PAGES[group]:
        st.session_state.page = PAGES[group][0]
    st.selectbox("Page", PAGES[group], key="page")

    st.divider()

    fields_df = db.fields()

    with st.expander("🚜 Farm profile", expanded=True):
        st.text_input("Farm name", key="farm_name", on_change=save_farm_name,
                      placeholder="Shown on PDF reports")
        if fields_df.empty:
            st.caption("No fields yet. Add one under Farm records, or load the demo farm below.")
        else:
            names = fields_df["name"].tolist()
            if "_select_field" in st.session_state:
                st.session_state.active_field = st.session_state.pop("_select_field")
            if st.session_state.get("active_field") not in names:
                st.session_state.active_field = names[0]
            st.selectbox("Active field", names, key="active_field")
            row = fields_df[fields_df.name == st.session_state.active_field].iloc[0]
            area = row.area_ha if st.session_state.area_unit == "ha" else row.area_ha / fert.HA_PER_ACRE
            st.caption(f"{area:.2f} {st.session_state.area_unit} · {row.soil_type or 'soil type not set'}")
            tests = db.soil_tests(int(row.id))
            if not tests.empty:
                last = tests.iloc[-1]
                st.markdown(
                    f"Last soil test {last.test_date}: index **{last.fertility_index:.0f}** "
                    + ui.pill(last.fertility_class),
                    unsafe_allow_html=True,
                )

    with st.expander("⚙️ Units & display"):
        st.selectbox("Area unit", ["ha", "acre"], key="area_unit")
        st.selectbox("Nutrient input unit", ["kg/ha", "mg/kg"], key="nutrient_unit",
                     help="Lab reports usually give kg/ha. Most soil sensors give mg/kg (ppm).")
        st.selectbox("Currency", CURRENCIES, key="currency")

    with st.expander("⚡ Quick soil check"):
        qn = st.number_input("N (kg/ha)", 0.0, 2000.0, 280.0, 10.0, key="q_n")
        qp = st.number_input("P (kg/ha)", 0.0, 300.0, 15.0, 1.0, key="q_p")
        qk = st.number_input("K (kg/ha)", 0.0, 2000.0, 150.0, 10.0, key="q_k")
        qph = st.slider("pH", 3.5, 10.0, 6.5, 0.1, key="q_ph")
        qr = analyze(SoilSample(qn, qp, qk, qph, 0.6, 0.5))
        st.markdown(
            f"Fertility index **{qr.fertility_index:.0f}** {ui.pill(qr.fertility_class)}",
            unsafe_allow_html=True,
        )
        st.caption("Assumes organic carbon 0.6% and EC 0.5. Use Soil analysis for the full report.")

    with st.expander("🗂️ Data tools"):
        if st.button("Load demo farm", width="stretch", disabled=not fields_df.empty,
                     help="Adds 3 sample fields with soil tests, harvests, processing and sales."):
            db.load_demo()
            st.rerun()
        if st.button("Retrain crop model", width="stretch"):
            with st.spinner("Training..."):
                crop_model.train()
                get_model.clear()
            st.success("Model retrained.")
        exports = {
            "Fields": db.fields(), "Soil tests": db.soil_tests(), "Harvests": db.harvests(),
            "Processing": db.processing(), "Sales": db.sales(),
        }
        if not fields_df.empty:
            farm_pdf_button("Download farm report (PDF)", key="side_farm_pdf", width="stretch",
                            type="primary")
        which = st.selectbox("Export table", list(exports))
        st.download_button(
            f"Download {which.lower()} (CSV)",
            exports[which].to_csv(index=False).encode(),
            file_name=f"agrisoil_{which.lower().replace(' ', '_')}.csv",
            mime="text/csv",
            width="stretch",
        )

    with st.expander("❓ Help"):
        st.markdown(
            "- **Close the sidebar**: the button at the top, the `«` arrow, or press **Esc**.\n"
            "- **Reopen it**: the green **Menu** button at the top left, or the `»` arrow.\n"
            "- Start with **Soil analysis**, then use **Fertilizer planner** for bag counts.\n"
            "- **Tools → Reports** makes PDF reports for the farm, a field or a soil test.\n"
            "- Values are guide figures. Check with your local extension office."
        )
        st.markdown("**The full manual** explains every screen, how to sample soil and how to upload lab files.")
        manual_buttons("side_manual", stacked=True)
        st.markdown("**Install AgriSoil** on another computer:")
        app_download_button("side_app_zip", width="stretch")


# ------------------------------------------------------------------ helpers
def money(x: float) -> str:
    return f"{st.session_state.currency}{x:,.2f}"


def area_label() -> str:
    return st.session_state.area_unit


def active_field_row():
    if st.session_state.get("active_field") is None or fields_df.empty:
        return None
    match = fields_df[fields_df.name == st.session_state.active_field]
    return None if match.empty else match.iloc[0]


def latest_test(field_id: int):
    t = db.soil_tests(field_id)
    return None if t.empty else t.iloc[-1]


def date_axis(fig: go.Figure, dates: pd.Series) -> None:
    """Readable date ticks; pad the range so a single test doesn't get a microsecond axis."""
    lo, hi = dates.min(), dates.max()
    pad = max((hi - lo) * 0.05, pd.Timedelta(days=20))
    fig.update_xaxes(tickformat="%b %Y", range=[lo - pad, hi + pad])


def gauge(value: float, title: str) -> go.Figure:
    fig = go.Figure(go.Indicator(
        mode="gauge+number",
        value=value,
        number={"suffix": " / 100"},
        title={"text": title},
        gauge={
            "axis": {"range": [0, 100]},
            "bar": {"color": "#1b5e20", "thickness": 0.3},
            "steps": [
                {"range": [0, 40], "color": "#f2b8b0"},
                {"range": [40, 60], "color": "#f8d7a8"},
                {"range": [60, 80], "color": "#d9ecc9"},
                {"range": [80, 100], "color": "#a5d6a7"},
            ],
        },
    ))
    fig.update_layout(height=260, margin=dict(l=35, r=35, t=50, b=10))
    return fig


# ------------------------------------------------------------------ pages
def page_dashboard():
    st.title("Farm dashboard")
    fields = db.fields()
    if fields.empty:
        st.info("No farm data yet. Open **Data tools** in the sidebar and click **Load demo farm**, "
                "or add your first field under Farm records.")
        c1, c2 = st.columns(2)
        c1.button("Analyze a soil sample →", on_click=go_to, args=("Soil analysis",))
        c2.button("Add a field →", on_click=go_to, args=("Fields & soil history",))
        return

    tests = db.soil_tests()
    harvests = db.harvests()
    proc = db.processing()
    sales = db.sales()

    farm_pdf_button("⬇ Download farm report (PDF)", key="dash_farm_pdf")

    latest = tests.sort_values("test_date").groupby("field").tail(1) if not tests.empty else tests
    total_area = fields.area_ha.sum()
    if st.session_state.area_unit == "acre":
        total_area /= fert.HA_PER_ACRE

    c = st.columns(5)
    c[0].metric(f"Fields ({total_area:.1f} {area_label()})", len(fields))
    c[1].metric("Avg fertility index", f"{latest.fertility_index.mean():.0f}" if not latest.empty else "–")
    c[2].metric("Harvested", f"{harvests.quantity_kg.sum() / 1000:.1f} t")
    loss = (proc.loss_kg.sum() / proc.input_kg.sum() * 100) if not proc.empty and proc.input_kg.sum() else 0
    c[3].metric("Processing loss", f"{loss:.1f}%")
    c[4].metric("Sales revenue", f"{st.session_state.currency}{sales.revenue.sum():,.0f}")

    left, right = st.columns(2)
    with left:
        st.subheader("Soil fertility by field")
        if latest.empty:
            st.caption("No soil tests yet.")
        else:
            fig = px.bar(latest, x="field", y="fertility_index", color="fertility_class",
                         color_discrete_map=ui.STATUS_COLORS, range_y=[0, 100],
                         labels={"fertility_index": "Fertility index", "field": "", "fertility_class": "Class"})
            fig.update_layout(height=320, margin=dict(t=10, b=10))
            st.plotly_chart(fig, width="stretch")
    with right:
        st.subheader("Revenue by crop")
        if sales.empty:
            st.caption("No sales recorded.")
        else:
            by_crop = sales.groupby("crop", as_index=False).revenue.sum()
            fig = px.pie(by_crop, names="crop", values="revenue", hole=0.5,
                         color_discrete_sequence=px.colors.sequential.Greens_r)
            fig.update_layout(height=320, margin=dict(t=10, b=10))
            st.plotly_chart(fig, width="stretch")

    left, right = st.columns(2)
    with left:
        st.subheader("Loss by processing stage")
        if proc.empty:
            st.caption("No processing records.")
        else:
            stage = proc.groupby("stage", as_index=False)[["input_kg", "loss_kg"]].sum()
            stage["loss_pct"] = (stage.loss_kg / stage.input_kg * 100).round(1)
            fig = px.bar(stage.sort_values("loss_pct"), x="loss_pct", y="stage", orientation="h",
                         labels={"loss_pct": "Loss %", "stage": ""}, color_discrete_sequence=["#8d6e63"])
            fig.update_layout(height=300, margin=dict(t=10, b=10))
            st.plotly_chart(fig, width="stretch")
    with right:
        st.subheader("Needs attention")
        flagged = 0
        for _, t in latest.iterrows():
            r = analyze(SoilSample(t.nitrogen, t.phosphorus, t.potassium, t.ph, t.organic_carbon, t.ec, t.moisture))
            lows = [n.name for n in r.nutrients if n.status == "Low"]
            issues = lows[:]
            if t.ph < 5.5 or t.ph > 8.5:
                issues.append(f"pH {t.ph:.1f}")
            if t.ec >= 2:
                issues.append(f"EC {t.ec:.1f}")
            if issues:
                flagged += 1
                st.markdown(f'<div class="advice"><b>{t.field}</b>: {", ".join(issues)}</div>',
                            unsafe_allow_html=True)
        stock = db.stock()
        for _, s in stock[stock.remaining_kg > 0].iterrows():
            st.markdown(f'<div class="advice"><b>{s.crop}</b> from {s.field}: '
                        f'{s.remaining_kg:,.0f} kg in stock, not yet sold</div>', unsafe_allow_html=True)
            flagged += 1
        if not flagged:
            st.success("Nothing flagged.")


def nutrient_inputs(prefix: str, defaults: dict) -> SoilSample:
    unit = st.session_state.nutrient_unit
    conv = mg_kg_to_kg_ha if unit == "mg/kg" else (lambda v: v)
    scale = 1 / 2.24 if unit == "mg/kg" else 1

    c = st.columns(3)
    n = c[0].number_input(f"Nitrogen, N ({unit})", 0.0, 3000.0, round(defaults["n"] * scale, 1), key=f"{prefix}n")
    p = c[1].number_input(f"Phosphorus, P ({unit})", 0.0, 500.0, round(defaults["p"] * scale, 1), key=f"{prefix}p")
    k = c[2].number_input(f"Potassium, K ({unit})", 0.0, 3000.0, round(defaults["k"] * scale, 1), key=f"{prefix}k")
    c = st.columns(4)
    ph = c[0].number_input("pH", 3.0, 11.0, float(defaults["ph"]), 0.1, key=f"{prefix}ph")
    oc = c[1].number_input("Organic carbon (%)", 0.0, 10.0, float(defaults["oc"]), 0.05, key=f"{prefix}oc")
    ec = c[2].number_input("EC (dS/m)", 0.0, 20.0, float(defaults["ec"]), 0.1, key=f"{prefix}ec")
    mo = c[3].number_input("Moisture (%)", 0.0, 100.0, float(defaults["mo"]), 1.0, key=f"{prefix}mo")

    micros = {}
    with st.expander("Micronutrients (optional, mg/kg)"):
        cols = st.columns(len(MICRO_LIMITS))
        for col, (el, limit) in zip(cols, MICRO_LIMITS.items()):
            v = col.number_input(el, 0.0, 500.0, 0.0, 0.1, key=f"{prefix}{el}",
                                 help=f"Deficient below {limit} mg/kg. Leave at 0 if not tested.")
            if v > 0:
                micros[el] = v

    return SoilSample(conv(n), conv(p), conv(k), ph, oc, ec, mo, micros)


def show_report(sample: SoilSample, report) -> None:
    left, right = st.columns([1, 1.4])
    with left:
        st.plotly_chart(gauge(report.fertility_index, "Fertility index"), width="stretch")
        st.markdown(f"Overall: {ui.pill(report.fertility_class)}", unsafe_allow_html=True)
        st.markdown(f"**pH:** {sample.ph:.1f}, {report.ph_class.lower()}  \n"
                    f"**Salinity:** EC {sample.ec:.1f} dS/m, {report.ec_class.lower()}")
    with right:
        rows = []
        for n in report.nutrients:
            lo, hi = NUTRIENT_LIMITS[n.key]
            rows.append({"Nutrient": n.name, "Value": round(n.value, 2), "Unit": n.unit,
                         "Status": n.status, "Medium range": f"{lo:g} – {hi:g}", "Score": round(n.score)})
        df = pd.DataFrame(rows)
        fig = px.bar(df, x="Score", y="Nutrient", color="Status", orientation="h", range_x=[0, 100],
                     color_discrete_map=ui.STATUS_COLORS, text="Value")
        fig.update_layout(height=250, margin=dict(t=10, b=10), yaxis_title="")
        st.plotly_chart(fig, width="stretch")
        st.dataframe(df.drop(columns="Score"), hide_index=True, width="stretch")

    st.subheader("What to do")
    for tip in report.advice:
        st.markdown(f'<div class="advice">{tip}</div>', unsafe_allow_html=True)


def soil_pdf_section(sample, report, field_name, test_date, source, key: str,
                     heading: bool = True) -> None:
    """Options and download button for a soil test PDF."""
    if heading:
        st.subheader("PDF report")
    st.caption("A printable report with the fertility score, nutrient table, recommendations "
               "and crops that fit. Add a fertilizer plan to include bag counts and cost.")
    c = st.columns([1.2, 1.4, 1, 1])
    with_plan = c[0].toggle("Include fertilizer plan", value=True, key=f"{key}_plan")
    plan = prices = None
    if with_plan:
        crop = c[1].selectbox("Crop", sorted(CROPS), key=f"{key}_crop",
                              index=sorted(CROPS).index("Maize"))
        fields = db.fields()
        area0 = 1.0
        if field_name and field_name in fields.name.tolist():
            a = fields[fields.name == field_name].area_ha.iloc[0]
            area0 = a if area_label() == "ha" else a / fert.HA_PER_ACRE
        area = c[2].number_input(f"Area ({area_label()})", 0.01, 10000.0, float(round(area0, 2)),
                                 key=f"{key}_area_{field_name}")
        p_source = c[3].selectbox("P source", ["DAP", "SSP"], key=f"{key}_psrc")
        plan = fert.plan(crop, fert.to_hectares(area, area_label()), report.status_of("N"),
                         report.status_of("P"), report.status_of("K"), p_source)
        # Use bag prices from the fertilizer planner if they were set there.
        prices = {prod: st.session_state.get(f"price_{prod}", d)
                  for prod, d in {"Urea": 30.0, "DAP": 45.0, "SSP": 15.0, "MOP": 35.0}.items()}
    with_climate = st.toggle("Include climate in crop matching", value=False, key=f"{key}_clim",
                             help="Otherwise crops are matched on N, P, K and pH only.")
    climate = None
    if with_climate:
        c = st.columns(3)
        climate = {
            "temperature": c[0].number_input("Avg temperature (°C)", 0.0, 45.0, 26.0, 0.5, key=f"{key}_t"),
            "humidity": c[1].number_input("Avg humidity (%)", 0.0, 100.0, 70.0, 1.0, key=f"{key}_h"),
            "rainfall": c[2].number_input("Season rainfall (mm)", 0.0, 4000.0, 800.0, 25.0, key=f"{key}_r"),
        }
    opts = report_opts()
    st.download_button(
        "⬇ Download soil test report (PDF)",
        data=lambda: pdf_report.soil_report_pdf(
            sample, report, farm_name=opts["farm_name"], field_name=field_name, test_date=test_date,
            source=source, plan=plan, prices=prices, currency=opts["currency"],
            area_unit=opts["area_unit"], climate=climate),
        file_name=f"soil_report_{slug(field_name or 'sample')}_{pd.to_datetime(test_date):%Y%m%d}.pdf",
        mime="application/pdf", type="primary", key=f"{key}_dl", on_click="ignore",
    )


def page_soil():
    st.title("Soil fertility analysis")
    st.caption("Enter lab or sensor results. Nutrients are classed Low / Medium / High against "
               "soil health card ranges, then combined into a 0-100 fertility index.")

    tab_one, tab_batch = st.tabs(["Enter one sample", "Upload a file (CSV / Excel)"])

    with tab_one:
        d = {"n": 280.0, "p": 15.0, "k": 150.0, "ph": 6.5, "oc": 0.6, "ec": 0.5, "mo": 25.0}
        prefix = "s_"
        row = active_field_row()
        if row is not None:
            t = latest_test(int(row.id))
            if t is not None and st.checkbox(f"Start from the last test of {row['name']}", value=False):
                d = {"n": t.nitrogen, "p": t.phosphorus, "k": t.potassium, "ph": t.ph,
                     "oc": t.organic_carbon, "ec": t.ec, "mo": t.moisture or 25.0}
                prefix = f"s_t{int(t.id)}_"
        prefix += st.session_state.nutrient_unit.replace("/", "")
        sample = nutrient_inputs(prefix, d)
        report = analyze(sample)
        st.session_state.last_sample = sample
        st.session_state.last_report = report

        st.divider()
        show_report(sample, report)

        st.divider()
        st.subheader("Save this test")
        fields = db.fields()
        if fields.empty:
            st.caption("Add a field first to save results.")
            fname, tdate, src = "", date.today(), ""
        else:
            c = st.columns([2, 1.3, 1.3, 1])
            names = fields.name.tolist()
            fname = c[0].selectbox("Field", names, index=names.index(st.session_state.get("active_field"))
                                   if st.session_state.get("active_field") in names else 0)
            tdate = c[1].date_input("Test date", date.today())
            src = c[2].selectbox("Source", ["Lab report", "Soil sensor", "Test kit", "Manual"])
            c[3].write("")
            if c[3].button("Save", type="primary", width="stretch"):
                fid = int(fields[fields.name == fname].id.iloc[0])
                db.add_soil_test(fid, tdate, sample, report, src)
                st.success(f"Saved to {fname}.")

        st.divider()
        soil_pdf_section(sample, report, fname, tdate, src, key="soil_page")

        st.divider()
        c1, c2 = st.columns(2)
        c1.button("Plan fertilizer for this soil →", on_click=go_to, args=("Fertilizer planner",))
        c2.button("Find crops for this soil →", on_click=go_to, args=("Crop recommendation",))

    with tab_batch:
        page_upload()


def page_upload() -> None:
    st.markdown(
        "Upload results from a **soil lab, test kit or sensor** as a CSV or Excel file, one row per sample. "
        "The app needs **N, P, K and pH**. Organic carbon, EC, moisture, sample ID, field and date are optional."
    )
    with st.expander("Which column names and units work?"):
        st.markdown(
            "- Names are matched loosely: `N`, `Nitrogen`, `Avail. N (kg/ha)` all mean nitrogen. "
            "Likewise `P`, `Olsen P`, `K`, `Exch. K`, `pH (1:2.5)`, `OC`, `EC`.\n"
            "- Units in the heading are converted: **mg/kg** or **ppm** to kg/ha (x 2.24), **P2O5** to P, "
            "**K2O** to K, **OM** (organic matter) to organic carbon, **uS/cm** to dS/m.\n"
            "- Commas or semicolons both work, and so do decimal commas (`6,5`).\n"
            "- Files from `tools/sensor_logger.py` upload as they are."
        )
        st.caption("Chapter 7 of the user manual covers uploading in detail, and Chapter 5 how to take a soil sample.")
        manual_buttons("upload_manual")
        c1, c2 = st.columns(2)
        c1.download_button("Template (CSV)", upload.TEMPLATE.to_csv(index=False).encode(),
                           "soil_template.csv", "text/csv", width="stretch")
        xbuf = io.BytesIO()
        upload.TEMPLATE.to_excel(xbuf, index=False)
        c2.download_button("Template (Excel)", xbuf.getvalue(), "soil_template.xlsx",
                           "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", width="stretch")

    c = st.columns([2, 1])
    up = c[0].file_uploader("Soil test file", type=["csv", "xlsx", "xls", "txt"])
    unit_choice = c[1].selectbox(
        "N, P, K units", ["Read from column headings", "kg/ha", "mg/kg (ppm)"],
        help="Use mg/kg for most sensors and some labs when the heading doesn't say.")
    if up is None:
        return

    unit = {"Read from column headings": "auto", "kg/ha": "kg/ha", "mg/kg (ppm)": "mg/kg"}[unit_choice]
    try:
        parsed = upload.parse(upload.read_file(up, up.name), unit)
    except upload.SoilFileError as e:
        st.error(str(e))
        return

    data = parsed.data
    for note in parsed.notes:
        st.info(note)
    with st.expander("How the columns were read"):
        st.write({k: v for k, v in parsed.mapping.items()})
        if parsed.ignored:
            st.caption("Ignored: " + ", ".join(parsed.ignored))

    result = upload.analyze_table(data)
    c = st.columns(4)
    c[0].metric("Samples", len(result))
    c[1].metric("Average index", f"{result['Fertility index'].mean():.0f}")
    c[2].metric("Low or very low", int(result["Fertility class"].isin(["Low", "Very low"]).sum()))
    c[3].metric("Acidic (pH < 5.5)", int((result.ph < 5.5).sum()))

    fig = px.bar(result, x="sample_id", y="Fertility index", color="Fertility class",
                 color_discrete_map=ui.STATUS_COLORS, range_y=[0, 100], labels={"sample_id": "Sample"})
    fig.update_layout(height=280, margin=dict(t=10, b=10))
    st.plotly_chart(fig, width="stretch")
    st.dataframe(result, hide_index=True, width="stretch")
    st.download_button("Download results (CSV)", result.to_csv(index=False).encode(),
                       "soil_results.csv", "text/csv")

    # Save to fields
    st.subheader("Save to your fields")
    fields = db.fields()
    if fields.empty:
        st.caption("Add a field under Farm records to save these results.")
    else:
        names = fields.name.tolist()
        has_field_col = "field" in data and data["field"].astype(str).isin(names).any()
        c = st.columns([2, 1.2, 1.2])
        options = (["Use the file's field column"] if has_field_col else []) + names
        target = c[0].selectbox("Field", options)
        has_dates = "date" in data and data["date"].notna().any()
        fallback_date = c[1].date_input("Test date" + (" (for rows without one)" if has_dates else ""),
                                        date.today(), key="up_date")
        src = c[2].selectbox("Source", ["Lab report", "Soil sensor", "Test kit", "Manual"], key="up_src")
        if target == "Use the file's field column":
            unknown = sorted(set(data["field"].astype(str)) - set(names))
            if unknown:
                st.caption("Rows for fields not in the app are skipped: " + ", ".join(unknown))
        if st.button(f"Save {len(data)} test(s)", type="primary"):
            saved = 0
            for _, r in data.iterrows():
                fname = str(r["field"]) if target == "Use the file's field column" else target
                if fname not in names:
                    continue
                d = r["date"] if has_dates and pd.notna(r.get("date")) else fallback_date
                sample = upload.to_sample(r)
                db.add_soil_test(int(fields[fields.name == fname].id.iloc[0]), d, sample, analyze(sample), src)
                saved += 1
            st.success(f"Saved {saved} test(s). See them under Farm records → Fields & soil history.")

    # One sample in full + PDF
    st.subheader("One sample in detail")
    sid = st.selectbox("Sample", list(range(len(data))), format_func=lambda i: str(data.sample_id.iloc[i]))
    row = data.iloc[sid]
    sample = upload.to_sample(row)
    rep = analyze(sample)
    show_report(sample, rep)
    fname = str(row["field"]) if "field" in data and pd.notna(row.get("field")) else ""
    tdate = row["date"] if "date" in data and pd.notna(row.get("date")) else date.today()
    soil_pdf_section(sample, rep, fname, tdate, "Uploaded file", key=f"up_{sid}")


def page_crops():
    st.title("Crop recommendation")
    bundle = get_model()

    d = {"N": 300.0, "P": 18.0, "K": 180.0, "pH": 6.5, "temperature": 26.0, "humidity": 70.0, "rainfall": 800.0}
    if "last_sample" in st.session_state:
        s = st.session_state.last_sample
        d.update(N=s.nitrogen, P=s.phosphorus, K=s.potassium, pH=s.ph)
        st.caption("Soil values are taken from your last soil analysis. Adjust the climate values for your season.")

    c = st.columns(4)
    v = {}
    v["N"] = c[0].number_input("N (kg/ha)", 0.0, 2000.0, float(round(d["N"], 1)))
    v["P"] = c[1].number_input("P (kg/ha)", 0.0, 300.0, float(round(d["P"], 1)))
    v["K"] = c[2].number_input("K (kg/ha)", 0.0, 2000.0, float(round(d["K"], 1)))
    v["pH"] = c[3].number_input("pH", 3.0, 11.0, float(d["pH"]), 0.1)
    c = st.columns(3)
    v["temperature"] = c[0].slider("Avg temperature (°C)", 0.0, 45.0, d["temperature"], 0.5)
    v["humidity"] = c[1].slider("Avg humidity (%)", 0.0, 100.0, d["humidity"], 1.0)
    v["rainfall"] = c[2].slider("Season rainfall (mm)", 0.0, 3500.0, d["rainfall"], 25.0)

    st.divider()
    left, right = st.columns([1, 1.3])
    with left:
        st.subheader("Model picks")
        top = crop_model.predict_top(bundle, v, k=3)
        for i, (crop, prob) in enumerate(top, 1):
            prof = CROPS[crop]
            st.markdown(f"**{i}. {crop}** · {prob * 100:.0f}% match")
            st.progress(min(prob, 1.0))
            st.caption(f"{prof.season}, about {prof.days} days to harvest. "
                       f"Typical dose N-P₂O₅-K₂O: {prof.dose[0]:g}-{prof.dose[1]:g}-{prof.dose[2]:g} kg/ha.")
        with st.expander("About the model"):
            st.write(f"Random Forest, 200 trees. Training data: {bundle['source']}. "
                     f"Hold-out accuracy: {bundle['accuracy'] * 100:.1f}%.")
            st.caption("To train on real records, save a CSV as data/crop_data.csv with columns "
                       f"{', '.join(FEATURES)}, label, then click Retrain in Data tools.")
            imp = crop_model.feature_importance(bundle)
            fig = px.bar(imp, x="importance", y="feature", orientation="h", color_discrete_sequence=["#2e7d32"])
            fig.update_layout(height=260, margin=dict(t=10, b=10), yaxis={"categoryorder": "total ascending"})
            st.plotly_chart(fig, width="stretch")
    with right:
        st.subheader("How every crop fits")
        ranked = rank_by_suitability(v)
        df = pd.DataFrame([{"Crop": c, "Fit %": s, "Outside range": "; ".join(m) or "all in range"}
                           for c, s, m in ranked])
        st.dataframe(df, hide_index=True, width="stretch", height=420,
                     column_config={"Fit %": st.column_config.ProgressColumn("Fit %", min_value=0, max_value=100, format="%.0f")})


def page_fertilizer():
    st.title("Fertilizer planner")
    st.caption("Standard crop doses, raised 25% for Low soils and cut 25% for High soils, "
               "converted to urea, DAP or SSP, and MOP.")

    rep = st.session_state.get("last_report")
    status_opts = ["Low", "Medium", "High"]
    d = {k: (rep.status_of(k) if rep else "Medium") for k in ("N", "P", "K")}
    if rep:
        st.info(f"Soil status filled in from your last analysis: N {d['N']}, P {d['P']}, K {d['K']}.")

    row = active_field_row()
    default_area = 1.0
    if row is not None:
        default_area = row.area_ha if area_label() == "ha" else row.area_ha / fert.HA_PER_ACRE

    c = st.columns(3)
    crop = c[0].selectbox("Crop", sorted(CROPS))
    area = c[1].number_input(f"Area ({area_label()})", 0.01, 10000.0, float(round(default_area, 2)), 0.1)
    p_source = c[2].selectbox("Phosphorus source", ["DAP", "SSP"],
                              help="SSP also supplies sulphur and calcium, but you need about 3x more of it.")
    c = st.columns(3)
    ns = c[0].selectbox("Soil N status", status_opts, index=status_opts.index(d["N"]))
    ps = c[1].selectbox("Soil P status", status_opts, index=status_opts.index(d["P"]))
    ks = c[2].selectbox("Soil K status", status_opts, index=status_opts.index(d["K"]))

    area_ha = fert.to_hectares(area, area_label())
    plan = fert.plan(crop, area_ha, ns, ps, ks, p_source)

    st.divider()
    left, right = st.columns([1, 1.3])
    with left:
        st.subheader("Nutrient need")
        need = pd.DataFrame({
            "Nutrient": ["N", "P₂O₅", "K₂O"],
            "Standard (kg/ha)": list(CROPS[crop].dose),
            "Adjusted (kg/ha)": [plan.need["N"], plan.need["P2O5"], plan.need["K2O"]],
        })
        st.dataframe(need, hide_index=True, width="stretch")
        st.subheader("Application schedule")
        for when, what in plan.schedule:
            st.markdown(f'<div class="advice"><b>{when}</b><br>{what}</div>', unsafe_allow_html=True)
    with right:
        st.subheader(f"Fertilizer for {area:g} {area_label()}")
        cur = st.session_state.currency
        prices = {}
        pc = st.columns(len(plan.products))
        default_price = {"Urea": 30.0, "DAP": 45.0, "SSP": 15.0, "MOP": 35.0}
        for col, prod in zip(pc, plan.products):
            prices[prod] = col.number_input(f"{prod} price per 50 kg bag ({cur})", 0.0, 10000.0,
                                            default_price.get(prod, 30.0), 1.0, key=f"price_{prod}")
        rows = []
        for prod, kg in plan.products.items():
            bags = kg / fert.BAG_KG
            rows.append({"Product": prod, "Total kg": round(kg, 1), "Bags (50 kg)": round(bags, 1),
                         "Bags to buy": int(-(-bags // 1)), "Cost": round(int(-(-bags // 1)) * prices[prod], 2)})
        table = pd.DataFrame(rows)
        st.dataframe(table, hide_index=True, width="stretch",
                     column_config={"Cost": st.column_config.NumberColumn(format=f"{cur}%.2f")})
        st.metric("Estimated cost", money(table.Cost.sum()))
        fig = px.bar(table, x="Product", y="Total kg", color="Product",
                     color_discrete_sequence=["#2e7d32", "#8d6e63", "#f9a825"])
        fig.update_layout(height=260, margin=dict(t=10, b=10), showlegend=False)
        st.plotly_chart(fig, width="stretch")


def page_fields():
    st.title("Fields & soil history")
    fields = db.fields()

    with st.expander("➕ Add a field", expanded=fields.empty):
        with st.form("add_field", clear_on_submit=True):
            c = st.columns([2, 1, 1.5])
            name = c[0].text_input("Field name")
            area = c[1].number_input(f"Area ({area_label()})", 0.01, 100000.0, 1.0)
            soil_type = c[2].selectbox("Soil type", ["Loam", "Clay", "Clay loam", "Sandy loam", "Sandy",
                                                     "Silt loam", "Laterite", "Black cotton", "Other"])
            c = st.columns([1, 1, 2])
            lat = c[0].number_input("Latitude", -90.0, 90.0, 0.0, format="%.4f")
            lon = c[1].number_input("Longitude", -180.0, 180.0, 0.0, format="%.4f")
            notes = c[2].text_input("Notes")
            if st.form_submit_button("Add field", type="primary"):
                if not name.strip():
                    st.error("Give the field a name.")
                elif name.strip() in fields.name.tolist():
                    st.error("A field with that name already exists.")
                else:
                    db.add_field(name, fert.to_hectares(area, area_label()), soil_type,
                                 lat or None, lon or None, notes)
                    st.session_state._select_field = name.strip()
                    st.rerun()

    if fields.empty:
        return

    show = fields.copy()
    if area_label() == "acre":
        show["area_ha"] = (show.area_ha / fert.HA_PER_ACRE).round(2)
    show = show.rename(columns={"area_ha": f"area ({area_label()})"})
    st.dataframe(show.drop(columns="id"), hide_index=True, width="stretch")

    st.subheader("Soil history")
    names = fields.name.tolist()
    fname = st.selectbox("Field", names, index=names.index(st.session_state.get("active_field"))
                         if st.session_state.get("active_field") in names else 0, key="hist_field")
    fid = int(fields[fields.name == fname].id.iloc[0])
    tests = db.soil_tests(fid)
    if tests.empty:
        st.caption("No soil tests saved for this field. Run one under Soil analysis and press Save.")
    else:
        tests["test_date"] = pd.to_datetime(tests.test_date)
        if len(tests) == 1:
            st.caption("Only one test so far. Trends appear after the next one.")
        c1, c2 = st.columns(2)
        long = tests.melt(id_vars="test_date", value_vars=["nitrogen", "phosphorus", "potassium"],
                          var_name="nutrient", value_name="kg/ha")
        fig = px.line(long, x="test_date", y="kg/ha", color="nutrient", markers=True,
                      color_discrete_sequence=["#2e7d32", "#8d6e63", "#f9a825"])
        fig.update_layout(height=300, margin=dict(t=30, b=10), title="NPK over time", xaxis_title="")
        date_axis(fig, tests.test_date)
        c1.plotly_chart(fig, width="stretch")
        fig = px.line(tests, x="test_date", y="fertility_index", markers=True, range_y=[0, 100],
                      color_discrete_sequence=["#1b5e20"])
        fig.update_layout(height=300, margin=dict(t=30, b=10), title="Fertility index", xaxis_title="")
        date_axis(fig, tests.test_date)
        c2.plotly_chart(fig, width="stretch")
        st.dataframe(tests.drop(columns=["field_id", "field"]), hide_index=True, width="stretch",
                     column_config={"test_date": st.column_config.DateColumn("test_date", format="YYYY-MM-DD")})
        c = st.columns([2, 1])
        tid = c[0].selectbox("Delete a test", tests.id, format_func=lambda i: f"#{i} · {tests[tests.id == i].test_date.iloc[0]:%Y-%m-%d}")
        c[1].write("")
        if c[1].button("Delete test"):
            db.delete_soil_test(int(tid))
            st.rerun()

    field_pdf_button(fid, fname, key="fields_page_pdf")

    with st.expander("Delete this field"):
        st.warning(f"Deleting {fname} also deletes its soil tests, harvests, processing and sales records.")
        if st.button(f"Delete {fname}", type="primary"):
            db.delete_field(fid)
            st.rerun()


def page_harvest():
    st.title("Harvest & processing")
    fields = db.fields()
    if fields.empty:
        st.info("Add a field first.")
        st.button("Go to fields →", on_click=go_to, args=("Fields & soil history",))
        return

    harvests = db.harvests()
    h_label = {int(r.id): f"#{r.id} {r.crop}, {r.field} ({r.harvest_date}, {r.quantity_kg:,.0f} kg)"
               for r in harvests.itertuples()}
    tab_h, tab_p, tab_s, tab_stock = st.tabs(["Harvests", "Processing", "Sales", "Stock"])

    with tab_h:
        with st.form("harvest", clear_on_submit=True):
            c = st.columns(5)
            fname = c[0].selectbox("Field", fields.name)
            crop = c[1].selectbox("Crop", sorted(CROPS) + ["Other"])
            hdate = c[2].date_input("Harvest date", date.today())
            qty = c[3].number_input("Quantity (kg)", 0.0, 1e7, 1000.0, 50.0)
            grade = c[4].selectbox("Grade", ["A", "B", "C", "Ungraded"])
            if st.form_submit_button("Record harvest", type="primary"):
                db.add_harvest(int(fields[fields.name == fname].id.iloc[0]), crop, hdate, qty, grade)
                st.rerun()
        if harvests.empty:
            st.caption("No harvests yet.")
        else:
            st.dataframe(harvests.drop(columns=["field_id", "area_ha"]), hide_index=True, width="stretch")
            fig = px.bar(harvests, x="field", y="yield_kg_ha", color="crop", barmode="group",
                         labels={"yield_kg_ha": "Yield (kg/ha)", "field": ""},
                         color_discrete_sequence=px.colors.qualitative.Safe)
            fig.update_layout(height=300, margin=dict(t=10, b=10))
            st.plotly_chart(fig, width="stretch")
            delete_row(harvests, h_label, db.delete_harvest, "harvest")

    with tab_p:
        if harvests.empty:
            st.caption("Record a harvest first.")
        else:
            with st.form("proc", clear_on_submit=True):
                c = st.columns([2.5, 1.5, 1.2])
                hid = c[0].selectbox("Harvest", list(h_label), format_func=h_label.get)
                stage = c[1].selectbox("Stage", PROCESS_STAGES)
                pdate = c[2].date_input("Date", date.today())
                c = st.columns([1, 1, 1, 2])
                inp = c[0].number_input("Input (kg)", 0.0, 1e7, 1000.0)
                out = c[1].number_input("Output (kg)", 0.0, 1e7, 950.0)
                moist = c[2].number_input("Moisture after (%)", 0.0, 100.0, 0.0, help="0 = not measured")
                notes = c[3].text_input("Notes")
                if st.form_submit_button("Record step", type="primary"):
                    if out > inp:
                        st.error("Output can't be more than input.")
                    else:
                        db.add_processing(hid, stage, pdate, inp, out, moist or None, notes)
                        st.rerun()
            st.caption("Safe storage moisture: maize 13%, rice paddy 14%, beans 13%, groundnut 8%, sorghum 12%.")
            proc = db.processing()
            if proc.empty:
                st.caption("No processing steps recorded.")
            else:
                st.dataframe(proc.drop(columns=["harvest_id"]), hide_index=True, width="stretch")
                p_label = {int(r.id): f"#{r.id} {r.stage}, {r.crop} ({r.process_date})" for r in proc.itertuples()}
                delete_row(proc, p_label, db.delete_processing, "step")

    with tab_s:
        if harvests.empty:
            st.caption("Record a harvest first.")
        else:
            cur = st.session_state.currency
            with st.form("sale", clear_on_submit=True):
                c = st.columns([2.5, 1.2, 1, 1, 1.5])
                hid = c[0].selectbox("Harvest", list(h_label), format_func=h_label.get)
                sdate = c[1].date_input("Date", date.today())
                qty = c[2].number_input("Qty (kg)", 0.0, 1e7, 100.0)
                price = c[3].number_input(f"Price/kg ({cur})", 0.0, 1e5, 0.5, 0.01)
                buyer = c[4].text_input("Buyer")
                if st.form_submit_button("Record sale", type="primary"):
                    db.add_sale(hid, sdate, qty, price, buyer)
                    st.rerun()
            sales = db.sales()
            if sales.empty:
                st.caption("No sales yet.")
            else:
                st.metric("Total revenue", money(sales.revenue.sum()))
                st.dataframe(sales.drop(columns=["harvest_id"]), hide_index=True, width="stretch",
                             column_config={"revenue": st.column_config.NumberColumn(format=f"{cur}%.2f"),
                                            "price_per_kg": st.column_config.NumberColumn(format=f"{cur}%.2f")})
                s_label = {int(r.id): f"#{r.id} {r.crop} to {r.buyer or 'unknown'} ({r.sale_date})" for r in sales.itertuples()}
                delete_row(sales, s_label, db.delete_sale, "sale")

    with tab_stock:
        stock = db.stock()
        if stock.empty:
            st.caption("Nothing in stock.")
        else:
            st.dataframe(stock, hide_index=True, width="stretch")
            long = stock.melt(id_vars=["crop", "field"], value_vars=["loss_kg", "sold_kg", "remaining_kg"],
                              var_name="where", value_name="kg")
            long["harvest"] = long.crop + " · " + long.field
            fig = px.bar(long, x="harvest", y="kg", color="where",
                         color_discrete_map={"loss_kg": "#c0392b", "sold_kg": "#2e7d32", "remaining_kg": "#f9a825"},
                         labels={"harvest": ""})
            fig.update_layout(height=320, margin=dict(t=10, b=10))
            st.plotly_chart(fig, width="stretch")


def delete_row(df, labels, fn, what):
    with st.expander(f"Delete a {what}"):
        c = st.columns([3, 1])
        rid = c[0].selectbox(what.capitalize(), list(labels), format_func=labels.get, key=f"del_{what}")
        c[1].write("")
        if c[1].button("Delete", key=f"del_btn_{what}"):
            fn(int(rid))
            st.rerun()


def page_weather():
    st.title("Weather & field advice")
    st.caption("7-day forecast from Open-Meteo (free, no key).")
    row = active_field_row()
    lat0 = float(row.latitude) if row is not None and pd.notna(row.latitude) else 5.6
    lon0 = float(row.longitude) if row is not None and pd.notna(row.longitude) else -0.19
    c = st.columns([1, 1, 1])
    lat = c[0].number_input("Latitude", -90.0, 90.0, lat0, format="%.4f")
    lon = c[1].number_input("Longitude", -180.0, 180.0, lon0, format="%.4f")
    c[2].write("")
    if c[2].button("Get forecast", type="primary", width="stretch") or "wx" in st.session_state:
        from agri import weather
        try:
            if st.session_state.get("wx_at") != (lat, lon):
                st.session_state.wx = weather.fetch_forecast(lat, lon)
                st.session_state.wx_at = (lat, lon)
            df = st.session_state.wx
        except Exception as e:
            st.session_state.pop("wx", None)
            st.error("Could not reach the weather service. Check the internet connection and try again.")
            with st.expander("Error details"):
                st.code(str(e))
            return
        c = st.columns(3)
        c[0].metric("Rain, next 7 days", f"{df.rain_mm.sum():.0f} mm")
        c[1].metric("Hottest day", f"{df.temp_max.max():.0f} °C")
        c[2].metric("Coolest night", f"{df.temp_min.min():.0f} °C")
        fig = go.Figure()
        fig.add_bar(x=df.date, y=df.rain_mm, name="Rain (mm)", marker_color="#64b5f6", yaxis="y2")
        fig.add_scatter(x=df.date, y=df.temp_max, name="Max °C", line=dict(color="#e53935"))
        fig.add_scatter(x=df.date, y=df.temp_min, name="Min °C", line=dict(color="#fb8c00"))
        fig.update_layout(height=340, margin=dict(t=10, b=10),
                          yaxis=dict(title="°C"), yaxis2=dict(title="mm", overlaying="y", side="right"))
        st.plotly_chart(fig, width="stretch")
        for tip in weather.field_advice(df):
            st.markdown(f'<div class="advice">{tip}</div>', unsafe_allow_html=True)


def page_reports():
    st.title("PDF reports")
    fields = db.fields()
    if not st.session_state.farm_name.strip():
        st.caption("Tip: set a farm name under Farm profile in the sidebar. It appears in every report header.")

    kinds = {
        "Farm report": "Every field's latest soil score and needs, then harvests, processing losses, "
                       "sales and stock for the whole farm.",
        "Field report": "One field: its latest soil test in full, soil history and trend, crops that "
                        "fit, and that field's harvests, processing and sales.",
        "Soil test report": "One saved soil test with recommendations, an optional fertilizer plan "
                            "with bag counts and cost, and crops that fit.",
    }
    kind = st.selectbox("Report type", list(kinds))
    st.info(kinds[kind])

    if fields.empty:
        st.warning("There is no farm data yet. Load the demo farm from Data tools in the sidebar, "
                   "or add a field first. For a one-off sample, use the PDF button on the Soil analysis page.")
        st.button("Go to Soil analysis →", on_click=go_to, args=("Soil analysis",))
        return

    names = fields.name.tolist()
    default = names.index(st.session_state.active_field) if st.session_state.get("active_field") in names else 0

    if kind == "Farm report":
        farm_pdf_button("⬇ Download farm report (PDF)", key="rep_farm_pdf", type="primary")

    elif kind == "Field report":
        fname = st.selectbox("Field", names, index=default, key="rep_field")
        fid = int(fields[fields.name == fname].id.iloc[0])
        n = len(db.soil_tests(fid))
        st.caption(f"{n} soil test{'s' if n != 1 else ''} saved for {fname}.")
        field_pdf_button(fid, fname, key="rep_field_pdf", type="primary")

    else:
        fname = st.selectbox("Field", names, index=default, key="rep_soil_field")
        fid = int(fields[fields.name == fname].id.iloc[0])
        tests = db.soil_tests(fid)
        if tests.empty:
            st.warning(f"No soil tests saved for {fname}. Run one on the Soil analysis page and press Save.")
            return
        labels = {int(r.id): f"{r.test_date} · index {r.fertility_index:.0f} ({r.fertility_class}) · {r.source or 'no source'}"
                  for r in tests.iloc[::-1].itertuples()}
        tid = st.selectbox("Soil test", list(labels), format_func=labels.get, key="rep_test")
        t = tests[tests.id == tid].iloc[0]
        sample = SoilSample(t.nitrogen, t.phosphorus, t.potassium, t.ph, t.organic_carbon, t.ec,
                            None if pd.isna(t.moisture) else t.moisture)
        soil_pdf_section(sample, analyze(sample), fname, t.test_date, t.source or "", key=f"rep_{tid}",
                         heading=False)


def page_help():
    st.title("Help")
    st.subheader("User manual")
    st.markdown(
        "An illustrated guide: installing, finding your way around, how fertility is judged, "
        "**taking a soil sample**, entering one result, **uploading lab or sensor files**, crops, fertilizer, "
        "records, reports, connecting a soil sensor, troubleshooting and a glossary. "
        "The PDF is for reading on screen or printing. The EPUB opens in e-reader and phone ebook apps "
        "(Apple Books, Google Play Books, Kindle via Send to Kindle)."
    )
    manual_buttons("help_manual")
    st.subheader("Download AgriSoil")
    st.markdown(
        "Install AgriSoil on another computer or give it to another farmer. The zip holds the program, "
        "start files for Windows, macOS and Linux, the manual and a sample lab file. "
        "**Your farm records are not included.** To move them too, copy `data/farm.db`.\n\n"
        "1. Install Python 3.10 or newer from python.org. On Windows, tick *Add python.exe to PATH*.\n"
        "2. Unzip the download into a folder you will keep.\n"
        "3. Double-click `start_agrisoil.bat` (Windows) or `start_agrisoil.command` (macOS), "
        "or run `./start_agrisoil.sh` (Linux). The first start needs internet and takes a few minutes."
    )
    app_download_button("help_app_zip")
    st.divider()
    st.markdown("""
### Using the sidebar
- **Close it** with the **Close sidebar** button at its top, the `«` arrow, or the **Esc** key.
- **Open it again** with the green **Menu** button at the top left of the page, or the `»` arrow.
- The **Section** and **Page** dropdowns move between screens. The expandable panels below them hold
  the farm profile, units, a quick soil check and data tools.

### How fertility is scored
Each nutrient gets a score from 0 to 100. It reaches 60 at the Low/Medium boundary and 100 at the top
of the Medium band. pH scores 100 between 6.0 and 7.5, and EC scores 100 below 1 dS/m. The fertility
index is a weighted average: N 25%, P 20%, K 20%, organic carbon 15%, pH 12%, EC 8%.

| Nutrient | Low | Medium | High |
|---|---|---|---|
| Available N (kg/ha) | < 280 | 280 – 560 | > 560 |
| Available P (kg/ha) | < 10 | 10 – 25 | > 25 |
| Available K (kg/ha) | < 110 | 110 – 280 | > 280 |
| Organic carbon (%) | < 0.5 | 0.5 – 0.75 | > 0.75 |

### PDF reports
Open **Tools → Reports** and pick a report type from the dropdown:

- **Farm report**: every field's soil score and needs, then harvests, processing losses, sales and stock.
- **Field report**: one field's latest test, soil history, crops that fit, and its own harvest records.
- **Soil test report**: one saved test with advice, an optional fertilizer plan and crop matches.

The Soil analysis page also has a PDF button for the sample you just entered, saved or not. The
dashboard and the **Data tools** panel have a one-click farm report. Set the **Farm name** under
Farm profile and it appears in every report header.

### Sensor readings
Most 7-in-1 soil sensors report N, P and K in mg/kg. Switch **Nutrient input unit** to mg/kg in the
sidebar and the app converts with kg/ha = mg/kg × 2.24 (top 15 cm of soil). Sensor NPK can be off by
20-30%, so check it against a lab test. The script `tools/sensor_logger.py` reads an RS485 sensor
from a Raspberry Pi or PC and writes a CSV you can upload on the Soil analysis page.

### Caveats
The ranges and doses are general guide values. Local soils, varieties and target yields change them,
so check plans with your local agricultural extension office.
""")


ROUTES = {
    "Dashboard": page_dashboard,
    "Soil analysis": page_soil,
    "Crop recommendation": page_crops,
    "Fertilizer planner": page_fertilizer,
    "Fields & soil history": page_fields,
    "Harvest & processing": page_harvest,
    "Reports": page_reports,
    "Weather": page_weather,
    "Help": page_help,
}

ROUTES[st.session_state.page]()
