# Depreciation Value & Salvage Value Formulas

This guide explains the exact formulas used in the **Depreciation Value** (`/financials/depreciation`) and **Salvage Value Records** (`/financials/salvage`) pages in plain, easy-to-read form, along with the codebase and accounting standards they are based on.

---

## 1. Capitalization Rule (₱20,000.00 Threshold)

Before computing depreciation or salvage value, the system checks the asset's **Purchase / Acquisition Cost**:

- **Capitalized PPE (`Acquisition Cost >= ₱20,000.00`):**
  Eligible for straight-line depreciation and salvage value.
- **Semi-Expendable Property (`Acquisition Cost < ₱20,000.00`):**
  Does **not** depreciate and has **no** salvage value:
  - `Salvage Value = ₱0.00`
  - `Annual Depreciation = ₱0.00`
  - `Monthly Depreciation = ₱0.00`
  - `Accumulated Depreciation = ₱0.00`
  - `Current Book Value = Acquisition Cost`

---

## 2. Salvage Value Records Formula

For Capitalized PPE (`>= ₱20,000.00`):

- **Standard 10% Rule (Default when no custom value is entered):**
  `Salvage Value = round(Acquisition Cost * 0.10, 2)`

- **Custom Appraised Value (when a custom `salvage_value > 0` is entered):**
  `Salvage Value = round(min(Custom Salvage Value, Acquisition Cost), 2)`

- **Semi-Expendable (`< ₱20,000.00`):**
  `Salvage Value = ₱0.00`

---

## 3. Straight-Line Depreciation Value Formulas

For Capitalized PPE (`>= ₱20,000.00`):

1. **Depreciable Amount:**
   `Depreciable Amount = max(0, round(Acquisition Cost - Salvage Value, 2))`

2. **Effective Useful Life (Years):**
   Uses the asset's `useful_life_years` if set (`> 0`); otherwise defaults to `5` years (or the category default below).

3. **Annual Depreciation (Yearly Depreciation):**
   `Annual Depreciation = round(Depreciable Amount / Useful Life, 2)`

4. **Monthly Depreciation:**
   `Monthly Depreciation = round(Annual Depreciation / 12, 2)`

5. **Asset Age (in Years):**
   `Asset Age = max(0, round(years between purchase_date and today, 2))`
   *(Returns `0` if `purchase_date` is not set.)*

6. **Accumulated Depreciation (Total Depreciation):**
   `Capped Age = min(Useful Life, Asset Age)`
   `Accumulated Depreciation = min(Depreciable Amount, round(Capped Age * Annual Depreciation, 2))`

7. **Current Book Value (Current Value):**
   `Current Book Value = max(Salvage Value, round(Acquisition Cost - Accumulated Depreciation, 2))`

---

## 4. Default Useful Life Schedule

| Asset Category / Type | Useful Life |
| :--- | :--- |
| **Transportation** (Vehicles, Ambulances, Fire Trucks) | 7 Years |
| **Emergency Equipment** (Generators, Pumps, Heavy Power) | 7 Years |
| **Rescue Equipment** (Boats, Chainsaws, Cutters) | 5 Years |
| **Communication Devices** (Two-Way Radios, Repeaters) | 5 Years |
| **Medical Supplies** (AEDs, Monitors) | 5 Years |
| **Information Technology** (Laptops, Servers, CCTV) | 5 Years |
| **Default PPE** | 5 Years |

---

## 5. Basis & Sources

### Codebase Implementation
- `app/Services/PhilippineAccountingStandardService.php` — Defines `CAPITALIZATION_THRESHOLD = 20000.00`, `DEFAULT_RESIDUAL_RATE = 0.10`, `USEFUL_LIFE_SCHEDULE`, `calculateSalvageValue()`, and `calculateDepreciableAmount()`.
- `app/Models/Asset.php` — Computes `calculated_salvage_value`, `depreciable_amount`, `annual_depreciation`, `monthly_depreciation`, `age_in_years`, `accumulated_depreciation`, and `current_book_value`.
- `app/Http/Controllers/AssetDepreciationController.php` & `app/Http/Controllers/AssetSalvageController.php` — Aggregates the page totals and KPI cards.
- `PHILIPPINE_GOVERNMENT_ACCOUNTING_STANDARD.md` — System accounting guide.

### Accounting Standards Reference
1. **COA Circular No. 2003-007** — Standard 10% residual/salvage value rule for tangible property, plant, and equipment (`DEFAULT_RESIDUAL_RATE = 0.10`).
2. **Government Accounting Manual (GAM) for Local Government Units (LGUs), Volume I, Chapter 10** — Straight-line depreciation method (`(Cost - Salvage Value) / Useful Life`) and standard useful life schedules.
3. **COA Circular No. 2022-004** (adapted in `PhilippineAccountingStandardService.php`) — Capitalization threshold framework separating Capitalized PPE from non-depreciable Semi-Expendable Property (configured in this system at `₱20,000.00` to cover barangay disaster response equipment).
