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

## 2. Salvage Value Records Formula (Depreciation Floor Limit)

For Capitalized PPE (`>= ₱20,000.00`):

- **Standard 10% Rule (Default when no custom value is entered):**
  `Salvage Value = round(Acquisition Cost * 0.10, 2)`

- **Custom Appraised Value (when a custom `salvage_value > 0` is entered):**
  `Salvage Value = round(min(Custom Salvage Value, Acquisition Cost), 2)`

- **Semi-Expendable (`< ₱20,000.00`):**
  `Salvage Value = ₱0.00`

*(Current Book Value cannot depreciate below this Salvage Value limit, and Accumulated Depreciation is capped at `AC − Salvage Value`.)*

---

## 3. Straight-Line Depreciation Value Formulas

For Capitalized PPE (`>= ₱20,000.00`):

1. **Depreciation Residual Value (`RV`, 5%):**
   `RV = round(AC * 0.05, 2)`

2. **Depreciable Amount:**
   `Depreciable Amount = max(0, round(AC - RV, 2))`

3. **Effective Useful Life (`UL`, in Years):**
   Uses the asset's `useful_life_years` if set (`> 0`); otherwise defaults to `5` years (or the category default below).

4. **Annual Depreciation (`D`):**
   `D = round((AC - RV) / UL, 2)`

5. **Monthly Depreciation (`MD`):**
   `MD = round((AC - RV) / (UL * 12), 2)`

6. **Asset Age (`N`, in Years):**
   `Asset Age = max(0, round(years between purchase_date and today, 2))`
   *(Returns `0` if `purchase_date` is not set.)*

7. **Accumulated Depreciation (`AD`):**
   `Capped Age = min(UL, N)`
   `Max Depreciable Limit = max(0, round(AC - Salvage Value, 2))`
   `AD = min(Max Depreciable Limit, round(Capped Age * D, 2))`

8. **Current Book Value (`BV`):**
   `BV = max(Salvage Value, round(AC - AD, 2))`

### Example Computation (Generator — 5% Residual Value with 10% Salvage Limit)

Suppose a barangay purchases a generator for `₱150,000.00` with a `10`-year useful life:

| Particulars | Value |
| :--- | :--- |
| Acquisition cost (`AC`) | ₱150,000.00 |
| Depreciation residual value (`RV` = 5%) | ₱7,500.00 |
| Useful life (`UL`) | 10 years |
| Depreciable amount (`AC - RV`) | ₱142,500.00 |
| Salvage value floor limit (`10%`) | ₱15,000.00 |

- **Annual Depreciation (`D`):** `(150,000 - 7,500) / 10 = ₱14,250.00 / year`
- **Monthly Depreciation (`MD`):** `(150,000 - 7,500) / (10 × 12) = ₱1,187.50 / month`
- **Accumulated Depreciation (`AD`) after 5 years (`N = 5`):** `14,250 × 5 = ₱71,250.00`
- **Current Book Value (`BV`) after 5 years:** `150,000 - 71,250 = ₱78,750.00`
- **At full depreciation (Year 10):** Stops at the **10% salvage value limit** (`BV = ₱15,000.00`, `AD` capped at `150,000 - 15,000 = ₱135,000.00`).

### Summary of Formulas

| Calculation | Formula |
| :--- | :--- |
| Depreciation residual value (`RV`) | `AC × 5%` |
| Salvage value limit (floor) | `AC × 10%` (or custom appraised salvage value) |
| Depreciable amount | `AC − RV` |
| Annual depreciation (`D`) | `(AC − RV) / UL` |
| Monthly depreciation (`MD`) | `(AC − RV) / (UL × 12)` |
| Accumulated depreciation (`AD`) | `D × N` (capped at `AC − Salvage Value`) |
| Current book value (`BV`) | `AC − AD` (floored at `Salvage Value`) |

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
- `app/Services/PhilippineAccountingStandardService.php` — Defines `CAPITALIZATION_THRESHOLD = 20000.00`, `DEFAULT_RESIDUAL_RATE = 0.10` (10% salvage limit), `DEPRECIATION_RESIDUAL_RATE = 0.05` (5% depreciation residual), `USEFUL_LIFE_SCHEDULE`, `calculateSalvageValue()`, `calculateDepreciationResidualValue()`, and `calculateDepreciableAmount()`.
- `app/Models/Asset.php` — Computes `calculated_salvage_value`, `depreciation_residual_value`, `depreciable_amount`, `annual_depreciation`, `monthly_depreciation`, `age_in_years`, `accumulated_depreciation`, and `current_book_value`.
- `app/Http/Controllers/AssetDepreciationController.php` & `app/Http/Controllers/AssetSalvageController.php` — Aggregates the page totals and KPI cards.
- `PHILIPPINE_GOVERNMENT_ACCOUNTING_STANDARD.md` — System accounting guide.

### Accounting Standards Reference
1. **COA Circular No. 2003-007** — Standard 10% residual/salvage value rule for tangible property, plant, and equipment (`DEFAULT_RESIDUAL_RATE = 0.10`).
2. **Government Accounting Manual (GAM) for Local Government Units (LGUs), Volume I, Chapter 10** — Straight-line depreciation method (`(Cost - Salvage Value) / Useful Life`) and standard useful life schedules.
3. **COA Circular No. 2022-004** (adapted in `PhilippineAccountingStandardService.php`) — Capitalization threshold framework separating Capitalized PPE from non-depreciable Semi-Expendable Property (configured in this system at `₱20,000.00` to cover barangay disaster response equipment).
