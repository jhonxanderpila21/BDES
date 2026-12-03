BARANGAY DISASTER ASSET INVENTORY AND MANAGEMENT SYSTEM (BDES)
Core Functionalities and Feature Specification: Inventory Role (inventory_officer)

1. EXECUTIVE SUMMARY AND ROLE SCOPE

The Inventory Officer (inventory_officer / operational alias bdrrmc_officer) is the primary custodian of disaster response equipment and materials within the Barangay Disaster Risk Reduction and Management Committee (BDRRMC).

The role is responsible for the full operational lifecycle of assets from custody intake, tagging, and specification logging to dispatch, field tracking, return inspection, accessories tracking, and warehouse consumables replenishment.

Core Operational Areas:
* Asset Registry and Specification Dossiers
* Field Deployments and Return Check-Ins
* Consumables Hub and Stock Refills
* Attachments and Accessories Stock
* Incident and Damaged Asset Reporting
* Audit Trail Oversight and Location Directory

2. ROLE PERMISSIONS AND GOVERNANCE BOUNDARIES

* Asset Registry: Full Create, Read, Update permissions. Hard delete is restricted to Administrator only. Decommissioning and retirement requires Barangay Captain authorization.
* Field Deployments: Authorized to create and manage dispatches to disaster response personnel and civilian resident borrowers.
* Returns and Custody Verification: Authorized to inspect returned assets, log damages or missing parts, and transition status back to Available.
* Operational Requirements: Full management of fuel, oil, batteries, and emergency supplies. Authorized to log refills and record consumption.
* Attachments and Accessories: Full management to create auxiliary gear, adjust stock counts, and monitor valuation.
* Incident and Damage Reports: Authorized to file field incident reports for damaged, lost, or malfunctioning assets.
* Audit Logs and Locations: Read-only inquiry and export of timestamped event logs, custody transfers, and location mappings.
* Work Orders and Repair Hub: Read-only access. Physical repairs and preventive maintenance work orders are reserved for Maintenance Officers.
* Financial Valuation and COA Depreciation: Read-only access. Depreciation schedules and asset disposal records are managed by Administrator.
* User and Account Governance: No access. System user accounts and role permissions are managed exclusively by Administrator.

3. CORE FUNCTIONALITY 1: ASSET REGISTRY AND TECHNICAL DOSSIERS

The Asset Registry serves as the central master catalog of all emergency response equipment, vehicles, power systems, medical gear, and rescue tools.

Key Capabilities:
* Intelligent SKU Generation:
  * Automatic standardized code generation based on Category and Type prefixes (e.g., RAD-001, GEN-002, STR-003).
* Batch Asset Ingestion:
  * Supports creating multiple identical units in a single batch with automatic sequential serial number and SKU tagging.
* Philippine Government Accounting Standards:
  * Integrates COA Circular No. 2022-004 and the Local Government Accounting Manual.
  * Automatically calculates standard useful life (years), depreciation schedules, and salvage value (default 5%) based on category and equipment classification.
* Specification Tracking:
  * Technical metadata: Brand, model, manufacturer, serial number, purchase date, acquisition cost, warranty expiration.
  * Operational parameters: Physical condition (excellent, good, fair, poor) and readiness status (available, deployed, under_maintenance, out_of_service, lost, retired).
  * Storage assignment: Assigned primary storage location, warehouse, or evacuation outpost.
* Digital Asset Dossier and Documents:
  * Direct upload of supporting technical documents, manuals, warranty certificates, and property acknowledgement receipts.
* Search and Filtering:
  * Real-time filtering by Category, Type, Location, Condition, and Operational Status.
  * Export registry records to CSV/Excel for inventory reporting.

4. CORE FUNCTIONALITY 2: FIELD DEPLOYMENTS AND OPERATIONS

Governs the authorized checkout, dispatch, and custody transfer of disaster response equipment during emergencies, drills, and community assistance.

Key Capabilities:
* Dual Borrower Custody Models:
  * Personnel and Rescue Teams:
    * Assigned to specific operational teams (e.g., Alpha Rescue Team, Tanod Night Watch, Medical Response Team) with a designated custodian.
  * Civic and Resident Borrowers:
    * Community residents borrowing disaster assistance items (e.g., water pumps, generators, tents, fire safety gear).
    * Mandatory verification capturing Resident Name, Contact Number, Street Address, Government ID Type (e.g., PhilSys, Driver's License, Voter's ID), and ID Number.
* Pre-Dispatch Verification:
  * Records the pre-deployment physical condition.
  * System ensures only assets in Available status can be deployed.
* Mission Logistics and Schedule:
  * Captures destination outpost, mission purpose, deployment date, and expected return date.
  * Automatically flags overdue deployments when the expected return date lapses.
* Proof-of-Dispatch Receipts:
  * Allows attaching scanned property acknowledgement receipts (PAR), borrower slips, and dispatch authorizations.
* Automated Lifecycle Transition:
  * Asset status automatically updates from Available to Deployed upon dispatch.

5. CORE FUNCTIONALITY 3: RETURN PROCESSING AND POST-OPERATION CHECK-IN

Governs post-mission return check-in, physical condition triage, and custody return.

Key Capabilities:
* Quick Return Lookup:
  * Fast retrieval of active deployments directly from the deployment console.
* Condition Grading:
  * Evaluates post-operation wear into standardized grades: excellent, good, fair, or poor.
* Return Categorization:
  * Received: Returned intact and operational.
  * Damage Noted: Damage sustained during field operation (triggers incident log).
  * Incomplete Accessories: Core unit returned with missing parts or cables.
* Damage and Missing Accessories Logging:
  * Dedicated input fields for specific damage notes and missing accessories.
  * Automatically updates the asset's assigned location if returned to a different storage site.
* Automated Restocking:
  * Immediately transitions asset status from Deployed back to Available.
  * Generates an immutable audit trail entry logging the receiver, returner, and post-operation physical condition.

6. CORE FUNCTIONALITY 4: ATTACHMENTS AND ACCESSORIES HUB

Governs modular attachments and supplemental equipment components (e.g., drone batteries, rescue boat outboard motors, chainsaw replacement chains, generator power cables).

Key Capabilities:
* Component Linking:
  * Attachments can be linked directly to a specific physical asset or mapped broadly to an entire asset type.
* Condition and Quantity Oversight:
  * Tracks individual condition (excellent, good, fair, poor) and quantities.
* Stock Adjustments:
  * Instant quantity increment and decrement modal controls.
  * Tracks unit values, total valuation, and category budget summaries.
* Readiness Status:
  * Status flags include Available, Attached, In Use, and Needs Replacement.

7. CORE FUNCTIONALITY 5: OPERATIONAL REQUIREMENTS AND CONSUMABLES

Governs warehouse supplies, fuel reserves, medical refills, and operational chemicals.

Key Capabilities:
* Reserve Level Monitoring:
  * Defines maximum capacity, minimum reserve threshold, and tracks current stock in appropriate units (Liters, Pieces, Sets, Boxes, Packs, Units).
  * Automated visual alerts when stock breaches the minimum reserve level.
* Stock Refills:
  * Record newly received stock quantities.
  * Captures unit cost, computed total cost, supplier details, and restock date.
  * Direct attachment of supplier receipts and delivery vouchers.
  * Maintains a historical restock log tracking all receiving events.
* Consumption Logging:
  * Deducts quantities consumed during operations, drills, or routine testing.
  * Automatically updates balances and prompts replenishment when nearing buffer thresholds.
* Equipment Allocation:
  * Maps specific consumable needs to emergency equipment types (e.g., 2-stroke oil for chainsaws, fuel for power generators).

8. CORE FUNCTIONALITY 6: REPORTED ASSETS AND INCIDENT LOGS

Allows filing and tracking reports for equipment that suffered damage, operational failure, loss, or theft.

Key Capabilities:
* Incident Report Creation:
  * Identifies affected asset, category, incident location, and incident type (damage, loss, theft, malfunction, routine wear).
  * Detailed description of the incident.
  * Upload photo evidence or supporting incident documentation.
* Lifecycle Status Pipeline:
  * Pending -> Under Review -> Approved / Investigating -> Resolved
* Audit History:
  * Every status transition is logged with timestamp, notes, and the user who processed the update.

9. CORE FUNCTIONALITY 7: TRACKING, LOCATIONS, AND AUDIT OVERSIGHT

Maintains complete transparency and compliance for local government audit standards.

Key Capabilities:
* Chronological Audit Trail:
  * Full chronological log of every create, update, deployment, return, and status change.
  * Captures previous vs. updated values, actor name, and timestamp.
  * Searchable and exportable to Excel/CSV for annual barangay and COA audits.
* Barangay Location Directory:
  * Directory of all designated storage locations (Barangay Hall, Evacuation Centers, Disaster Outposts, Sub-stations).
  * Real-time equipment headcounts per location.
* Dashboard Operational Alerts:
  * Real-time visibility into overdue deployments.
  * High-risk assets monitoring (items marked out of service, lost, or in poor condition).

10. STANDARD OPERATING PROCEDURES (SOP)

* New Asset Registration:
  * Step 1: Open Asset Registry and click "Register Asset".
  * Step 2: Select Category and Type (system auto-computes SKU and COA lifespan).
  * Step 3: Enter Serial Number, Acquisition Cost, Storage Location, and Condition.
  * Step 4: Upload supporting delivery receipt / Property Acknowledgement Receipt (PAR) and submit.

* Equipment Deployment:
  * Step 1: Navigate to Deployments and click "New Deployment".
  * Step 2: Select an available asset and destination.
  * Step 3: Choose borrower type: Personnel (team and custodian) or Resident (with government ID, contact, and address).
  * Step 4: Set expected return date, attach authorization receipt/form, and confirm deployment.

* Return and Custody Intake:
  * Step 1: Navigate to Deployments and locate the active deployment record.
  * Step 2: Click the "Return Asset" button.
  * Step 3: Perform physical inspection and grade condition (excellent, good, fair, poor).
  * Step 4: Record any damage notes or missing accessories, select return location, and confirm return.

* Consumables Stock Refill:
  * Step 1: Go to Operational Requirements and select the consumable/supply item.
  * Step 2: Click "Refill Stock".
  * Step 3: Enter quantity added, unit cost, supplier name, and notes.
  * Step 4: Attach official receipt or delivery voucher and confirm to update stock balances.
