# ACAS answers (received 2 Dec 2026) and what they change

## Group-wide rules (apply to every company)
- Flow: enquiry, quotation, approval, customer acceptance, payment, fulfilment, closure.
- Controls: approved prices, discount limits, invoices, receipts, payment tracking, **expenses and profitability reporting**.
- Roles: subsidiary management, Group Management (exceptional approvals), Finance and Administration.

## Per company
| Company | Answer | What it changes |
|---|---|---|
| Homes | Payment plans: outright, instalments, special arrangements with approval. Reservation: 48 h provisional without payment; confirm with fee/deposit; extension needs management. Land development is a **joint venture** (ACAS provides land, developer funds and builds, completed properties shared by ratio). Transactions: sell own properties, source property for clients, acquire on behalf of clients. Agents earn **commission**. Land and building sales VAT-exempt | Reservation with 48 h expiry and fee; JV agreement record with sharing ratio and allocation of completed units; commission calculation per agent; transaction types; VAT per line |
| Pharmaceutical | Products, medical supplies, wellness products and authorised health services (so dispensing IS possible). Catalogue pending. One-off, recurring and contract services. Outreach: sponsor/payer recorded separately from **beneficiaries**, with services received and quantities | Keeps the `pharmacy` type (batches and expiry), adds services, recurring/contract orders, beneficiary records per outreach |
| Helion | Serials recorded on stock receipt and linked to customer and warranty on sale. Finance decides VAT. Seven roles: System Administrator, Management, Sales Manager, Sales Representative, Inventory/Store Officer, Finance Officer, Technical/After-Sales Officer. Installation: included, optional or separate per product | Serial table, warranty, seven roles, installation as an order line or included flag per product |
| Kezong | Sources to order AND resells from stock. Records goods, country of origin, suppliers, currencies **NGN, USD, CNY, EUR, GBP**. Fees: fixed, percentage or markup on cost. Customs via licensed agents/forwarders. Documents: PO, commercial invoice, packing list, shipping docs, customs records, delivery notes, payment evidence | Multi-currency with exchange rate, procurement flow, shipment record with document checklist, agents as suppliers, fee types |
| T & T | Sells own vehicles AND sources for clients. Workshop: repairs, servicing, parts, labour, technicians, prices. Fleet: client-owned management, company-owned leasing, other. Logistics priced by distance, fixed trip, weight or contract. Five units: Vehicle Sales, Vehicle Sourcing, Workshop/Repairs, Fleet Management, Logistics | Five child companies; job cards; leasing; trip pricing models |
| UFDB | Services: consultancy, farm management, establishment, crop support, livestock management, monitoring, training. One-off, seasonal programmes, ongoing contracts. **Several farms per customer**, each with profile (location, size, activities, crops/livestock, **expenses, performance**). Field officers see assigned farms/jobs only; supervisors and management broader. Sells inputs (seeds, fertiliser, feed, agrochemicals, equipment) with stock | Farm profile with expenses and performance, officer-restricted access, input stock (existing stock lots) |

## Still open
- Homes: commission structure and rates; JV sharing ratios (per deal, so entered per agreement, no fixed value needed); reservation fee amount.
- Pharmaceutical, Helion: catalogues pending.
- Farms: terms and conditions wording; section 2 of the PDF (purchases/processing). Kezong's procurement answer may cover it.
- Everyone: terms and conditions wording.

## Build order (shared first)
- **S1 Quotations with approval and VAT: written (see WIRING-quotations.md).**
- S2 Expenses and profitability (group-wide requirement, needed by every company).
- S3 Seven-role permissions and approval levels, audit trail, restricted "assigned only" access (Helion roles, UFDB field officers).
- S4 Leads: PDF stages, lead source, follow-up date/next action, open follow-ups list.
- S5 Documents screen and customer timeline (calls, emails, meetings, complaints).
- S6 Service jobs (one module for Pharmaceutical, UFDB, T & T workshop, Helion installation and tickets).
- S7 Instalment schedules (Homes, Helion, Kezong staged payments).
- S8 Reports additions (lead conversion, staff performance, receivables, expenses and profit).
Then company-specific: Homes, Helion, Kezong, T & T, UFDB, Pharmaceutical.
