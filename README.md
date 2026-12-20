# -pysphere-assignment-1
My first python page on github

The original assignment is in `contribution/m.py` (a voltage calculator). The rest of the repo is **AgriSoil**, a soil fertility and farm processing app.

## AgriSoil

A Streamlit web app that reads soil test results, scores fertility, recommends crops and fertilizer, and tracks harvests from the field through processing to sale.

### Download and run

The easiest way to install AgriSoil is the package zip, `AgriSoil-1.1.0.zip`. It holds the program, start files for each system, the manual and sample files, and no farm records. Build it with `python tools/build_package.py` (it lands in `dist/`), or download it from a running copy at **Help → Download AgriSoil** or the sidebar's **Help** panel.

1. Install Python 3.10 or newer from python.org. On Windows, tick **Add python.exe to PATH**.
2. Unzip the package.
3. Start it: double-click `start_agrisoil.bat` on Windows or `start_agrisoil.command` on macOS, or run `./start_agrisoil.sh` on Linux.

The first start creates a private environment in `.venv` and installs the libraries, which needs internet and a few minutes. Later starts are quick. `INSTALL.txt` in the package has the same steps and fixes for common problems.

### Run it from the source

```bash
pip install -r requirements.txt
streamlit run app.py
```

It opens at http://localhost:8501. To try it with sample data, open **Data tools** in the sidebar and click **Load demo farm**.

### User manual

The illustrated user manual is in [`docs/manual`](docs/manual), as a PDF ebook ([AgriSoil_User_Manual.pdf](docs/manual/AgriSoil_User_Manual.pdf)) and an EPUB for e-readers and phone ebook apps. Inside the app, it downloads from the **Help** page, the sidebar's **Help** panel and the file-upload tab.

It covers installing, the screens, how fertility is judged, **how to take a soil sample** and get it tested, entering one result, **uploading lab, test-kit or sensor files**, crops, fertilizer, records, reports, wiring a soil sensor, troubleshooting, and a glossary with unit conversions.

The text is in `docs/manual/manual.md`. After editing it, rebuild both files with:

```bash
python tools/build_manual.py
```

### Sidebar

- **Close it** with the **Close sidebar** button at the top, the `«` arrow, or the **Esc** key.
- **Reopen it** with the green **Menu** button at the top left of the page, or the `»` arrow.
- Two dropdowns, **Section** and **Page**, move between screens.
- Five collapsible dropdown panels: **Farm profile** (farm name, active field and its last soil score), **Units & display** (ha or acre, kg/ha or mg/kg, currency), **Quick soil check** (instant score from N, P, K and pH), **Data tools** (demo data, model retraining, farm PDF report, CSV export) and **Help**.

### Pages

| Page | What it does |
|---|---|
| Dashboard | Farm totals, fertility by field, revenue by crop, processing losses, fields and stock that need attention |
| Soil analysis | Classes N, P, K and organic carbon as Low, Medium or High; checks pH, salinity (EC) and micronutrients; gives a 0-100 fertility index and plain advice (lime and gypsum rates, manure, micronutrient fixes). The upload tab reads a CSV or Excel file of many samples (see below) |
| Crop recommendation | Random Forest model's top 3 crops, plus a fit score for all 18 crops showing which conditions are out of range |
| Fertilizer planner | Adjusts the crop's standard N-P₂O₅-K₂O dose to the soil test, converts it to urea, DAP or SSP, and MOP in kg and 50 kg bags, with a cost estimate and a split-application schedule |
| Fields & soil history | Add fields, see NPK and fertility trends from saved tests |
| Harvest & processing | Record harvests, processing steps (drying, milling and so on) with losses, sales, and remaining stock |
| Reports | PDF reports: whole farm, one field, or one soil test (see below) |
| Weather | 7-day Open-Meteo forecast for a field with fertilizer and drying advice |

### Uploading soil test files

On **Soil analysis → Upload a file (CSV / Excel)**, upload results from a lab, test kit or sensor, one row per sample. Only N, P, K and pH are required. Column names are matched loosely (`N`, `Avail. N (kg/ha)`, `Olsen P`, `Exch. K`, `pH (1:2.5)`, `OC`, `EC` and so on). Units in the headings are converted: mg/kg or ppm to kg/ha, P2O5 to P, K2O to K, organic matter to organic carbon, and uS/cm to dS/m. Semicolon-separated files and decimal commas also work. The app scores every row, lets you download the results, saves the rows to your fields (using the file's field and date columns if it has them), and makes a PDF for any one sample. A sample lab file is at `docs/manual/sample_lab_results.xlsx`.

### PDF reports

Open **Tools → Reports** and choose a type from the dropdown:

- **Farm report**: summary figures, fertility by field with a chart, what each field needs, then harvests, processing loss by stage, sales by crop and remaining stock.
- **Field report**: one field's latest soil test in full, its test history and how the score changed, crops that fit, and that field's harvest, processing and sales records.
- **Soil test report**: the fertility index on a scale, nutrient table and score bars, micronutrients, recommendations, an optional fertilizer plan with 50 kg bag counts and cost, and the six best-fitting crops.

The Soil analysis page has a PDF button for the sample on screen, even unsaved. The dashboard and the **Data tools** panel have a one-click farm report. Put your farm's name under **Farm profile** and it appears in each report header. Samples are in [`docs/sample_reports`](docs/sample_reports).

Reports are built with fpdf2 and its built-in Helvetica font, so they need no font files or browser. That font only covers Western European characters, so currency signs are written as codes in the PDF (GH₵ becomes GHS, ₦ becomes NGN).

### How fertility is scored

| Nutrient | Low | Medium | High |
|---|---|---|---|
| Available N (kg/ha) | < 280 | 280 – 560 | > 560 |
| Available P (kg/ha) | < 10 | 10 – 25 | > 25 |
| Available K (kg/ha) | < 110 | 110 – 280 | > 280 |
| Organic carbon (%) | < 0.5 | 0.5 – 0.75 | > 0.75 |

Each nutrient scores 60 at the Low/Medium line and 100 at the top of Medium. pH scores 100 between 6.0 and 7.5, and EC scores 100 below 1 dS/m. The index weights them N 25%, P 20%, K 20%, organic carbon 15%, pH 12%, EC 8%.

Fertilizer doses go up 25% for Low soils and down 25% for High soils. These are general guide values, so check them with a local extension office for your soils and varieties.

### Crop model

With no data file, the model trains on rows generated from the crop ranges in `agri/crops.py`, so it only knows what those ranges say. For a real model, put a CSV at `data/crop_data.csv` with columns `N, P, K, pH, temperature, humidity, rainfall, label` (N, P and K in kg/ha) and click **Retrain crop model** in the sidebar.

### Soil sensors

`tools/sensor_logger.py` reads a 7-in-1 RS485 NPK/pH/EC/moisture sensor through a USB-to-RS485 adapter (Raspberry Pi or PC), converts mg/kg to kg/ha, and writes a CSV you can upload on the Soil analysis page.

```bash
pip install minimalmodbus
python tools/sensor_logger.py --port /dev/ttyUSB0 --count 10 --every 60
python tools/sensor_logger.py --simulate --count 5    # no hardware needed
```

The register map in the script fits many low-cost sensors, but check your sensor's datasheet. Cheap probes can be 20-30% off on NPK, so compare them with a lab test.

### Project layout

```
app.py                 Streamlit app, sidebar and pages
agri/soil.py           Nutrient classes, fertility index, advice
agri/crops.py          18 crop profiles and range matching
agri/fertilizer.py     Dose adjustment and product amounts
agri/model.py          Random Forest crop recommender
agri/db.py             SQLite storage (data/farm.db)
agri/report.py         PDF reports (farm, field, soil test)
agri/upload.py         Reads lab, test-kit and sensor files (CSV / Excel)
agri/weather.py        Open-Meteo forecast
agri/ui.py             Sidebar close/open controls and styling
tools/sensor_logger.py RS485 soil sensor reader
tools/build_manual.py  Builds the user manual (PDF and EPUB)
tools/build_package.py Builds the download zip (dist/AgriSoil-<version>.zip)
agri/package.py        What goes into the download zip
start_agrisoil.*       Start files for Windows (.bat), macOS (.command), Linux (.sh)
docs/manual/           Manual source, screenshots and built ebooks
tests/                 pytest tests
```

### Tests

```bash
pip install -r requirements-dev.txt
python -m pytest
```
