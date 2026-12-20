---
title: AgriSoil User Manual
subtitle: Soil fertility testing, fertilizer planning and farm records
version: 1.1
---

# Welcome to AgriSoil

AgriSoil is a farm program that runs in your web browser. You give it the results of a soil test, and it tells you how fertile the soil is, what is missing, which crops suit it, and how many bags of fertilizer to buy. It also keeps your farm records: fields, soil tests, harvests, processing and sales. Any of it can be printed as a PDF report.

This manual covers everything from installing the program to reading a soil report. You don't need to know anything about computers beyond using a browser, and you don't need to be a soil scientist. Each soil term is explained the first time it comes up, and the glossary at the end lists them all.

## What AgriSoil does

- **Scores soil fertility.** It rates nitrogen, phosphorus, potassium and organic carbon as Low, Medium or High, checks pH and salinity, and combines everything into one fertility index from 0 to 100.
- **Gives plain advice.** For example: "Soil is acidic (pH 5.3): apply about 1.8 t/ha of agricultural lime, 2-4 weeks before sowing."
- **Reads lab files.** Upload a CSV or Excel file from a soil lab, test kit or sensor and every sample is scored at once.
- **Recommends crops** from 18 common crops, using a machine-learning model and a range check.
- **Plans fertilizer** in kilograms and 50 kg bags of urea, DAP or SSP, and MOP, with the cost and when to apply each part.
- **Keeps records** of fields, soil tests over the years, harvests, processing losses, sales and stock.
- **Makes PDF reports** for the whole farm, one field, or one soil test.

## What you need

- A computer (Windows, Mac or Linux) or a Raspberry Pi, with Python 3.10 or newer.
- A web browser such as Chrome, Edge or Firefox.
- Soil test results. Chapter 5 explains how to get them.
- An internet connection, but only for installing and for the weather forecast. Everything else works offline.

> **Note:** AgriSoil cannot look at soil itself. It works from numbers: what a lab, a test kit or a soil sensor measured. Chapter 5 explains how to take a good sample and get it measured. A photo of soil cannot show its nutrients.

# Installing and starting

## Install once

1. Install Python 3.10 or newer from python.org. On Windows, tick **Add python.exe to PATH** on the first screen of the installer.
2. Get the AgriSoil package, `AgriSoil-1.1.0.zip`. If someone already runs AgriSoil, they can download it for you from **Help → Download AgriSoil**.
3. Unzip it into a folder you will keep, such as Documents. Don't run it from inside the zip.

## Start the program

Double-click the start file for your computer:

| Computer | Start file |
|---|---|
| Windows | `start_agrisoil.bat` |
| macOS | `start_agrisoil.command` (the first time, right-click it, choose Open, then Open again) |
| Linux | run `./start_agrisoil.sh` in a terminal |

The first start sets AgriSoil up. It downloads the libraries it uses, which takes a few minutes and needs internet. Later starts take a few seconds and work offline, apart from the weather page.

Your browser opens at **http://localhost:8501** with AgriSoil inside. If it doesn't, type that address into the browser yourself. A black terminal window stays open while you use the program. Close it to stop AgriSoil.

> **Note:** If the start file says Python is missing, install it (step 1) and start again. If setup stops halfway, delete the hidden `.venv` folder inside AgriSoil and start again. Your farm records are not in it.

## Starting it by hand

People who prefer a terminal can skip the start files. In the AgriSoil folder, run `pip install -r requirements.txt` once, then `streamlit run app.py` each time.

![AgriSoil the first time it starts, with no farm data yet](images/01_first_start.jpg)

## Where your data is kept

Everything you save goes into one file: `data/farm.db` in the AgriSoil folder. To back up your farm, copy that file somewhere safe. To move to another computer, copy it into the same place there. Nothing is sent over the internet.

> **Tip:** Back up `data/farm.db` after each season's soil tests and harvest. It is small and easy to copy to a USB stick or phone.

# Finding your way around

The screen has two parts: the **sidebar** on the left with menus and settings, and the **main page** on the right, where you work.

![The dashboard with the sidebar open](images/03_dashboard.jpg)

## Trying the demo farm

To explore before entering your own data, open the **Data tools** panel in the sidebar and click **Load demo farm**. This adds three sample fields with soil tests, harvests, processing steps and sales. The button only works while the farm is empty, so it never overwrites your own records.

![The Data tools panel, with the Load demo farm button](images/02_data_tools.jpg)

## Opening and closing the sidebar

Close the sidebar to give the main page more room, which helps on a small screen or a tablet. There are three ways:

1. Click **Close sidebar** at the top of the sidebar.
2. Press the **Esc** key on your keyboard.
3. Click the double arrow at the top right of the sidebar.

When the sidebar is closed, a green **Menu** button appears at the top left of the page. Click it to bring the sidebar back.

![The sidebar closed. The green Menu button at the top left reopens it.](images/05_sidebar_closed.jpg)

## Moving between pages

At the top of the sidebar are two dropdown menus. **Section** picks a group of pages, and **Page** picks a page in that group.

| Section | Pages |
|---|---|
| Overview | Dashboard |
| Soil | Soil analysis, Crop recommendation, Fertilizer planner |
| Farm records | Fields & soil history, Harvest & processing |
| Tools | Reports, Weather, Help |

Some pages also have buttons that take you to the next step, such as **Plan fertilizer for this soil**.

## The sidebar panels

Below the menus are five panels. Click a panel's name to open or close it.

- **Farm profile.** Your farm's name, which appears on PDF reports, and the **active field**. Many pages start with the active field selected, and the panel shows that field's size and latest soil score.
- **Units & display.** Hectares or acres, the unit your N, P and K numbers come in (kg/ha or mg/kg), and your currency.
- **Quick soil check.** Type N, P and K and move the pH slider to get a rough fertility score at once. It is handy in the field. Use Soil analysis for the full result.
- **Data tools.** Load the demo farm, retrain the crop model, download a farm PDF report, or export any table as a CSV file for Excel.
- **Help.** A short reminder of the controls, with download links for this manual.

![The Farm profile and Units & display panels](images/06_sidebar_panels.jpg)

## The dashboard

The dashboard shows the whole farm at a glance: number of fields and total area, the average fertility index, tonnes harvested, the share of the harvest lost in processing, and sales revenue. Below are charts of soil fertility by field, revenue by crop and loss by processing stage. The **Needs attention** list names fields with low nutrients, bad pH or salty soil, and harvests that haven't been sold yet.

![Lower half of the dashboard: processing losses and the Needs attention list](images/04_dashboard_lower.jpg)

# How soil fertility is judged

This chapter explains what the numbers mean. You don't need it to use the program, but it helps you trust and question the results.

## The nutrients and measurements

**Nitrogen (N)** makes leaves and stems grow and gives plants their green colour. It is used up and washed out quickly, so it needs topping up every season. Low N shows as pale, yellowing older leaves.

**Phosphorus (P)** feeds roots, flowering and seed. It moves very little in soil, which is why it is placed near the seed at planting. Low P shows as stunted plants, sometimes with purple leaves.

**Potassium (K)** helps plants use water, resist disease and fill grain and fruit. Low K shows as brown, scorched leaf edges.

**Organic carbon (OC)** measures how much organic matter (decayed plant material and manure) the soil holds. Soil with more organic matter holds more water and nutrients and crumbles well. Organic matter is about 1.72 times the organic carbon figure.

**pH** measures how acidic or alkaline the soil is, on a scale where 7 is neutral. Most crops grow best between 6.0 and 7.5. Outside that range, nutrients already in the soil get locked up, so fertilizer works poorly.

**EC (electrical conductivity)** measures salt in the soil, in dS/m (decisiemens per metre). Above about 4 dS/m, most crops struggle to take up water.

**Micronutrients** such as zinc, iron, boron and sulphur are needed only in small amounts, but a shortage can still cut yields badly.

## Low, Medium and High

AgriSoil uses the ranges printed on soil health cards:

| Measurement | Low | Medium | High |
|---|---|---|---|
| Available nitrogen, N (kg/ha) | below 280 | 280 to 560 | above 560 |
| Available phosphorus, P (kg/ha) | below 10 | 10 to 25 | above 25 |
| Available potassium, K (kg/ha) | below 110 | 110 to 280 | above 280 |
| Organic carbon (%) | below 0.5 | 0.5 to 0.75 | above 0.75 |

| pH | Description |
|---|---|
| below 4.5 | Extremely acidic |
| 4.5 to 5.5 | Strongly acidic: lime needed |
| 5.5 to 6.0 | Moderately acidic |
| 6.0 to 6.5 | Slightly acidic |
| 6.5 to 7.5 | Neutral: best for most crops |
| 7.5 to 8.5 | Moderately alkaline |
| above 8.5 | Strongly alkaline: gypsum needed |

| EC (dS/m) | Salinity |
|---|---|
| below 1 | Normal |
| 1 to 2 | Slightly saline |
| 2 to 4 | Moderately saline: avoid sensitive crops |
| 4 and above | Highly saline |

## The fertility index

Each measurement gets a score out of 100. A nutrient scores 60 when it just reaches Medium, and 100 at the top of Medium. pH scores 100 between 6.0 and 7.5 and less the further it is outside that range. EC scores 100 below 1 dS/m.

The scores are then averaged, with more weight on the main nutrients:

| Part | Weight |
|---|---|
| Nitrogen | 25% |
| Phosphorus | 20% |
| Potassium | 20% |
| Organic carbon | 15% |
| pH | 12% |
| EC (salinity) | 8% |

The result is the **fertility index**: 80 or more is **High**, 60 to 79 **Medium**, 40 to 59 **Low**, and below 40 **Very low**.

> **Note:** These ranges and doses are general guide values. Soils, crop varieties and yield targets differ from place to place. When your local agricultural extension office gives different advice for your area, follow theirs.

# Getting your soil tested

A soil report is only as good as the sample behind it. A handful of soil from one spot can be very different from the rest of the field. This chapter shows how to take a sample that represents the whole field.

## What you need

- A clean bucket (plastic, not metal, which can affect the zinc and iron results).
- A soil auger, a probe or a spade.
- A strong plastic bag or cloth bag for each field.
- A marker pen and labels.

## Taking the sample, step by step

1. **One sample per field.** If part of a field looks different, such as a wet corner or a different soil colour, sample it separately.
2. **Walk in a zigzag** across the field and stop at 10 to 20 spots. Stay away from field edges, paths, trees, manure heaps and spots where fertilizer was just spread.
3. **At each spot**, scrape away surface litter and dig down to **15 cm** (about the length of a hand) for most crops, or 30 cm for tree crops and sugarcane. Cut a thin slice of soil from the side of the hole, top to bottom.
4. **Put all the slices in the bucket** and mix them well, breaking up lumps and removing stones and roots.
5. **Keep about half a kilogram** (two cupped handfuls) of the mixed soil. Spread it out to dry in the shade, not in the sun or an oven.
6. **Bag and label it** with the farm name, field name, date and the crop you plan to grow.

> **Tip:** Sample at the same time each year, ideally 3 to 4 weeks before planting, and never within 2 months of applying fertilizer or lime. Retest each field every 2 to 3 years, or every year if you are fixing a problem.

## Three ways to measure the sample

**A soil testing laboratory** gives the most accurate results. Ask for: available N, P and K, pH, organic carbon and EC. If you can, add zinc, boron and sulphur. Ask for N, P and K in **kg/ha**. If the lab gives mg/kg or ppm instead, AgriSoil converts them for you. Government soil health card programmes often test for free or at low cost.

**A test kit** uses chemicals and colour charts. It is cheap and quick for pH, and gives rough N, P and K levels. Use the middle of the colour band it shows as your number.

**A soil sensor** pushed into moist soil reads N, P, K, pH, EC, moisture and temperature in seconds. It is good for regular checks and spotting changes. Low-cost sensors can be 20 to 30% off on N, P and K, so compare them with one lab test. Chapter 14 shows how to connect one.

## Getting the results into AgriSoil

| You have | Do this | Chapter |
|---|---|---|
| One paper report or a few numbers | Type them in on Soil analysis | 6 |
| A file of results (CSV or Excel) | Upload it on Soil analysis | 7 |
| A soil sensor | Run the sensor logger, then upload its file | 14 |

# Testing one soil sample

Open **Soil** then **Soil analysis**, and stay on the **Enter one sample** tab.

## Step 1: enter the numbers

Type each result into its box. N, P and K go in the unit shown in the label, normally kg/ha. If your numbers are in mg/kg or ppm, as from most sensors, first open **Units & display** in the sidebar and set **Nutrient input unit** to mg/kg. AgriSoil then converts with 1 mg/kg = 2.24 kg/ha.

If you measured micronutrients, open **Micronutrients** and type them in mg/kg. Leave any you didn't test at 0.

To start from a field's last saved test, tick **Start from the last test of** that field and change only what is different.

![Entering a sample: N 230, P 9, K 105 kg/ha, pH 5.3, organic carbon 0.42%](images/07_soil_entry.jpg)

## Step 2: read the result

The results update as you type, with no button to press.

- The **gauge** shows the fertility index out of 100, coloured from red (very low) to green (high).
- The **bars** show each nutrient's score, coloured red for Low, orange for Medium and green for High. The number at the end of each bar is your actual value.
- The **table** shows each value next to the Medium range, so you can see how far off it is.
- Below the gauge, **pH** and **Salinity** are described in words.

![Results for the sample: fertility index 58 (Low), with all four nutrients Low](images/08_soil_results.jpg)

In this example, every nutrient is below Medium and the pH of 5.3 is strongly acidic, so the index is 57.9: **Low**.

## Step 3: follow the advice

Under **What to do** is a list of actions in plain words. For the example sample:

- Nitrogen is low: split nitrogen into 2-3 doses and grow a legume in the rotation.
- Phosphorus is low: place DAP or SSP near the seed row at sowing, where roots reach it early.
- Potassium is low: apply muriate of potash (MOP); return crop residues to the field.
- Organic carbon is low: add 5-10 t/ha farmyard manure or compost, and avoid burning residues.
- Soil is acidic (pH 5.3): apply about 1.8 t/ha of agricultural lime, 2-4 weeks before sowing.

![The What to do list](images/09_soil_advice.jpg)

> **Tip:** Fix pH first. Fertilizer on acidic soil is partly wasted because the plant can't take it up. Lime takes a few weeks to work, so apply it well before planting.

## Step 4: save it and print it

Under **Save this test**, choose the field, the test date and where the result came from (lab, sensor, kit or manual), then click **Save**. The test is added to that field's history.

Under **PDF report**, choose whether to include a fertilizer plan (and for which crop), then click **Download soil test report (PDF)**. You can download a report without saving the test.

![Saving the test and making a PDF report](images/10_soil_save_pdf.jpg)

# Uploading a file of results

When a lab sends results for many samples, or a sensor logs readings all day, upload the whole file instead of typing it in. Open **Soil** then **Soil analysis** and choose the **Upload a file (CSV / Excel)** tab.

![The upload tab, with the guide to column names open](images/11_upload_start.jpg)

## Preparing the file

Use one row per sample and one column per measurement. CSV and Excel (.xlsx) both work. AgriSoil needs four columns: **N, P, K and pH**. These are optional: organic carbon, EC, moisture, sample ID, field name and date.

The easiest start is a template. Open **Which column names and units work?** and download **Template (CSV)** or **Template (Excel)**, then fill it in.

Lab files rarely use the same headings, so AgriSoil recognises many common names:

| Measurement | Headings that work |
|---|---|
| Nitrogen | N, Nitrogen, Avail. N, Available N |
| Phosphorus | P, Phosphorus, Olsen P, Bray P, Avail. P |
| Phosphate | P2O5, Available P2O5, Phosphate |
| Potassium | K, Potassium, Exch. K, Exchangeable K |
| Potash | K2O, Potash |
| pH | pH, Soil pH, pH (1:2.5), pH water |
| Organic carbon | OC, Organic carbon, SOC |
| Organic matter | OM, Organic matter, SOM |
| Salinity | EC, Electrical conductivity, Conductivity |
| Sample name | Sample ID, Sample, Lab No, ID, Code |
| Field | Field, Field name, Plot, Block |
| Date | Date, Test date, Sampling date |

Capital letters, spaces and dots don't matter.

## Automatic unit conversion

Put the unit in the heading, such as `Avail. N (mg/kg)` or `EC (uS/cm)`, and AgriSoil converts it:

| In your file | Converted to | How |
|---|---|---|
| N, P or K in mg/kg or ppm | kg/ha | multiplied by 2.24 |
| P2O5 | P | multiplied by 0.4364 |
| K2O | K | multiplied by 0.8301 |
| Organic matter (OM) | Organic carbon | divided by 1.724 |
| EC in uS/cm | dS/m | divided by 1000 |
| EC in mS/m | dS/m | divided by 100 |

If your headings don't say the unit, use the **N, P, K units** dropdown next to the upload box to choose kg/ha or mg/kg. Files using semicolons, and decimal commas such as `6,5`, also work.

## Uploading, step by step

1. Click **Browse files** (or drag the file onto the box) and choose your file.
2. Read the blue notes. They say what was converted and what was assumed. For example, if there is no EC column, AgriSoil assumes 0.5 for every sample and tells you, because that makes the score less reliable.
3. Open **How the columns were read** to check that each heading matched the right measurement. Columns AgriSoil didn't recognise are listed as ignored.
4. Look at the summary: number of samples, the average index, how many are Low or very low, and how many are acidic. The chart shows each sample's index.
5. Click **Download results (CSV)** to get the file back with the scores and the top advice for each sample added.

![An uploaded lab file: 4 samples, average index 70](images/12_upload_results.jpg)

![The results table, one row per sample](images/13_upload_table.jpg)

## Saving uploaded results to your fields

Under **Save to your fields**:

- If your file has a **Field** column with the same names as your fields in AgriSoil, choose **Use the file's field column** and each row goes to its own field. Rows for fields AgriSoil doesn't have are skipped, and it lists them.
- Otherwise, pick one field for all the rows.
- If the file has a **Date** column, those dates are used. The date box covers rows without one.

Click **Save** and the tests appear under **Farm records** then **Fields & soil history**.

![Saving all uploaded rows to their fields](images/14_upload_save.jpg)

## One sample in detail

At the bottom of the upload tab, choose any sample from the list to see its full result: the gauge, nutrient bars, table and advice, as in Chapter 6. A PDF report button for that sample is underneath.

## When a file won't load

| Message | What to do |
|---|---|
| Missing columns for: ph | The file has no pH column, or its heading isn't recognised. Rename the heading to `pH`. |
| Skipped 2 row(s) with a blank or non-numeric N, P, K or pH | Those rows have empty cells or text such as "n/a". Fill them in or delete them. |
| Could not read the file | The file is damaged or isn't really CSV or Excel. Open it in Excel and save it again as .xlsx or .csv. |
| Numbers look 2 to 3 times too small | The file is in mg/kg but the heading doesn't say so. Set **N, P, K units** to mg/kg. |

# Choosing crops

Open **Soil** then **Crop recommendation**. If you just analysed a sample, its N, P, K and pH are filled in already. Set the three climate sliders for your growing season: average temperature, average humidity and total rainfall over the season.

![Crop recommendation: model picks on the left, every crop's fit on the right](images/15_crops.jpg)

## Reading the results

**Model picks** on the left are the three crops a machine-learning model (a Random Forest) thinks fit best, with a match percentage, the season, days to harvest and the usual fertilizer dose.

**How every crop fits** on the right checks all 18 crops against their preferred ranges and shows a fit score. The **Outside range** column says exactly what doesn't match, for example "rainfall low (800 vs 1000-1800)". Use this to see whether a crop could work with lime, fertilizer or irrigation.

The 18 crops are rice, wheat, maize, sorghum, pearl millet, cotton, sugarcane, groundnut, soybean, chickpea, beans, cassava, potato, tomato, onion, banana, cocoa and yam.

## About the model

The model starts trained on example data generated from each crop's ranges, so it knows only what those ranges say. It gets better with real records. Make a CSV file named `crop_data.csv` in the `data` folder, with these columns: `N, P, K, pH, temperature, humidity, rainfall, label`, where `label` is the crop that did well. Then click **Retrain crop model** in **Data tools**. Open **About the model** to see where the training data came from and how accurate the model is.

# Planning fertilizer

Open **Soil** then **Fertilizer planner**.

![The fertilizer planner](images/16_fertilizer.jpg)

## How the plan is worked out

1. Each crop has a standard dose of N, P2O5 and K2O in kg/ha. For maize it is 150-75-40.
2. The dose is adjusted to your soil: **25% more** where the soil is Low, the same where it is Medium, and **25% less** where it is High. If you analysed a sample first, the Low, Medium and High settings are filled in for you.
3. The adjusted dose is turned into fertilizer products:
   - **DAP** (18% N, 46% P2O5) or **SSP** (16% P2O5) supplies the phosphorus.
   - **MOP** (60% K2O) supplies the potassium.
   - **Urea** (46% N) supplies the rest of the nitrogen, after counting the nitrogen already in the DAP.
4. The amounts are multiplied by your area and divided into 50 kg bags.

## A worked example

Maize on 1 hectare of soil that is Low in N, P and K:

| | N | P2O5 | K2O |
|---|---|---|---|
| Standard dose (kg/ha) | 150 | 75 | 40 |
| Adjusted for Low soil (+25%) | 187.5 | 93.8 | 50 |

| Product | Amount | 50 kg bags | Bags to buy |
|---|---|---|---|
| DAP | 203.9 kg | 4.1 | 5 |
| Urea | 327.8 kg | 6.6 | 7 |
| MOP | 83.3 kg | 1.7 | 2 |

The schedule splits the urea into three parts so less of it is washed away:

- At sowing: all the DAP (203.9 kg), all the MOP (83.3 kg) and a third of the urea (109.3 kg).
- 3 to 5 weeks after sowing: a third of the urea (109.3 kg).
- At flowering: the last third of the urea (109.3 kg).

## Cost

Type in the price of a 50 kg bag of each product. The table shows the cost of the bags you need to buy, and **Estimated cost** gives the total. These prices are also used in PDF reports.

![Application schedule and cost](images/17_fertilizer_lower.jpg)

> **Tip:** Choose SSP instead of DAP when your soil is short of sulphur or calcium. SSP contains both, but you need about three times as much of it.

# Fields and soil history

Open **Farm records** then **Fields & soil history**.

## Adding a field

Click **Add a field**. Give it a name, its area, its soil type, and optionally its latitude and longitude (used for the weather forecast; any map app on a phone shows them). Then click **Add field**.

![Adding a field](images/18_fields_add.jpg)

## Watching the soil change

Under **Soil history**, choose a field. Two charts show N, P and K over time and the fertility index over time, and a table lists every test. This is how you see whether lime, manure and fertilizer are working.

![North plot's history: N, P and K up and the fertility index rising after a year of treatment](images/19_soil_history.jpg)

A **Field report (PDF)** button for the chosen field is underneath. To remove a wrong test, choose it in **Delete a test**. To remove a whole field and all its records, use **Delete this field**. Both deletions are permanent.

# Harvests, processing and sales

Open **Farm records** then **Harvest & processing**. The page has four tabs.

## Harvests

Choose the field, crop, date, quantity in kg and grade, then click **Record harvest**. The table and chart show each harvest's **yield per hectare**, so fields can be compared fairly.

![Recording harvests and comparing yields](images/20_harvests.jpg)

## Processing

Each time a harvest goes through a step (cleaning, sorting, drying, threshing, milling, packaging or storage), record what went in and what came out. AgriSoil works out the loss. The dashboard then shows which step loses the most, so you know where to improve.

![Processing steps with the loss at each](images/21_processing.jpg)

Grain must be dried to a safe moisture before storage, or it rots and attracts insects:

| Crop | Safe storage moisture |
|---|---|
| Maize | 13% |
| Rice (paddy) | 14% |
| Beans | 13% |
| Sorghum | 12% |
| Groundnut | 8% |

## Sales and stock

On **Sales**, record the harvest, date, quantity, price per kg and buyer. **Stock** shows, for each harvest, how much was lost, how much was sold and how much is left.

![Stock: lost (red), sold (green) and remaining (yellow) for each harvest](images/22_stock.jpg)

# Weather

Open **Tools** then **Weather**. The field's latitude and longitude are filled in if you saved them. Click **Get forecast** for a 7-day forecast of rain and temperature from Open-Meteo, a free weather service, with advice such as:

- Heavy rain expected: hold off on urea and spraying, since rain washes them away.
- Little rain coming: irrigate after applying fertilizer.
- A dry spell: a good time to sun-dry harvested grain.

![The weather page](images/24_weather.jpg)

This page needs an internet connection. Everything else in AgriSoil works offline.

# PDF reports

Open **Tools** then **Reports** and choose a report from the **Report type** dropdown.

![The Reports page](images/23_reports.jpg)

| Report | What's in it |
|---|---|
| Farm report | Summary figures, fertility of every field with a chart, what each field needs, harvests, processing losses, sales and stock |
| Field report | One field's latest test in full, its soil history and trend, crops that fit, and its own harvests, processing and sales |
| Soil test report | One test: fertility scale, nutrient table, micronutrients, recommendations, a fertilizer plan with bags and cost, and crops that fit |

Click the download button and the PDF is saved to your Downloads folder. Shortcut buttons are also on the dashboard (farm report), the Fields page (field report), Soil analysis and the upload tab (soil test report), and in **Data tools** (farm report).

Type your farm's name under **Farm profile** in the sidebar and it appears at the top of every report.

> **Note:** The reports use a standard font that can't show some currency symbols, so they are written as codes: GH₵ appears as GHS, ₦ as NGN and ₹ as INR. The app itself shows the symbols.

# Connecting a soil sensor

A 7-in-1 soil sensor measures N, P, K, pH, EC, moisture and temperature. AgriSoil includes a small program that reads one and saves its readings to a file you can upload.

## What you need

- A 7-in-1 RS485 soil sensor (often sold as an "NPK soil sensor").
- A USB-to-RS485 adapter.
- A 12 V DC power supply for the sensor (check its label; most accept 5 to 30 V).
- A Raspberry Pi or any computer with AgriSoil installed.

## Wiring

The sensor usually has four wires. Check the colours on its datasheet, as they differ between makers.

| Sensor wire | Connect to |
|---|---|
| Brown (power +) | Power supply + |
| Black (ground) | Power supply - |
| Yellow (A) | Adapter A or A+ |
| Blue (B) | Adapter B or B- |

## Reading the sensor

Push the sensor fully into moist soil, then run:

```
pip install minimalmodbus
python tools/sensor_logger.py --port /dev/ttyUSB0 --count 10 --every 60
```

This takes 10 readings, one a minute, and adds them to `data/sensor_readings.csv`. On Windows the port is named like `COM3` (Device Manager lists it under Ports). To try the program without a sensor, add `--simulate`.

The logger converts mg/kg to kg/ha for you. Upload the file on Soil analysis (Chapter 7) and it is read as it is.

> **Tip:** Sensors don't measure organic carbon, so the logger records 0.6% unless you give the lab value with `--oc 0.45`. Clean the probes after each use, and check the sensor against a lab test at least once a season.

# Troubleshooting

**The browser didn't open.** Type http://localhost:8501 into the browser while the terminal is still running.

**"streamlit is not recognized" or "command not found".** You started it by hand and the install step didn't finish. Use the start file for your computer instead, or run `pip install -r requirements.txt` again and watch for errors. On Windows, reinstall Python with **Add python.exe to PATH** ticked.

**My numbers look wrong.** Check the units. A sensor value of 120 mg/kg N is about 269 kg/ha. If it was entered as kg/ha, the soil looks much poorer than it is. Set **Nutrient input unit** in the sidebar to match your source.

**The fertility index seems high, but one nutrient is very low.** The index is an average, so a strong result in one area can hide a weak one. Always read the nutrient table and the advice, not just the number.

**The weather page says it could not reach the service.** The computer is offline, or a firewall blocks api.open-meteo.com.

**Load demo farm is greyed out.** It only works on an empty farm, to protect your records. Start a fresh farm by renaming `data/farm.db` (to keep it) and restarting the program.

**I deleted something by mistake.** Deletions are permanent. Copy back your latest backup of `data/farm.db`.

# Glossary and quick reference

## Glossary

| Term | Meaning |
|---|---|
| Available nutrient | The part of a nutrient in the soil that plants can take up this season |
| DAP | Diammonium phosphate fertilizer, 18% N and 46% P2O5 |
| dS/m | Decisiemens per metre, the unit of soil salinity (EC) |
| EC | Electrical conductivity, a measure of salt in the soil |
| Fertility index | AgriSoil's 0 to 100 score combining N, P, K, organic carbon, pH and EC |
| Gypsum | Calcium sulphate, used to fix alkaline (sodic) soils |
| kg/ha | Kilograms per hectare |
| Lime | Ground limestone, used to raise the pH of acidic soil |
| mg/kg (ppm) | Milligrams per kilogram of soil, the same as parts per million |
| MOP | Muriate of potash fertilizer, 60% K2O |
| Organic carbon | Carbon in soil organic matter; a sign of soil health |
| P2O5, K2O | The oxide forms fertilizer labels use for phosphorus and potassium |
| pH | How acidic (below 7) or alkaline (above 7) the soil is |
| SSP | Single super phosphate fertilizer, 16% P2O5, with sulphur and calcium |
| Urea | Nitrogen fertilizer, 46% N |

## Conversions

| From | To | Multiply by |
|---|---|---|
| mg/kg (ppm) of N, P or K | kg/ha (top 15 cm) | 2.24 |
| P2O5 | P | 0.4364 |
| P | P2O5 | 2.29 |
| K2O | K | 0.8301 |
| K | K2O | 1.205 |
| Organic matter | Organic carbon | 0.58 |
| Hectares | Acres | 2.471 |
| Acres | Hectares | 0.4047 |
| uS/cm | dS/m | 0.001 |
