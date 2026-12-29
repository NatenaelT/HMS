
BETANOR HOSPITALITY
Software Requirements Specification (SRS)
Multi-tenant hotel, restaurant and hospitality management SaaS
Prepared for: Betanor General Trading P.L.C.Version: 1.2 (Revised proposed baseline)Date: 29 December 2026Owner: Product Management / BetanorStatus: For stakeholder and technical validation
Executive decision
Build one configurable, tenant-isolated platform for hotels, restaurants, cafés, resorts and hospitality groups. Sell access through configurable subscription packages rather than custom forks. Each customer operates its own properties, outlets, staff, records and brand. Betanor operates one Laravel/PHP modular platform on cPanel-compatible hosting, with a separate control plane, Chapa billing, capacity entitlements and tenant subdomains. Tenant admins save English and Amharic translations independently. Offer browser-based cloud operation and a managed hybrid LAN edge for participating properties/outlets.
Prioritize a fast touch-friendly LAN-capable restaurant POS and hotel front desk, then unify stock, finance, customer records and reporting. Chapa checkout is mandatory for Betanor subscription purchasing and renewal; customer merchant payments are a separate business domain. Configuration must not require source-code edits for normal commercial, content and operational administration. New executable business logic, security changes and integrations remain controlled engineering work.
Document map
Section
Contents
1–3
Product scope, packaging, users and tenancy
4–5
Experience design and detailed functional requirements
6–8
Business rules, data model, architecture and integrations
9–10
Security, performance, availability, testing and acceptance
11–12
Implementation roadmap, rollout, operating model and decisions
 
Revision 1.2 adopts the ESPHO reference deployment model (Laravel/cPanel) and tenant-managed English/Amharic localization, retaining Chapa, capacity plans, subdomains, LAN continuity and devices.
1. Product scope and objectives
1.1 Intended outcomes
Provide a fast, easy-to-learn experience for receptionists, waiters, cashiers, kitchen staff and managers.
Support one restaurant, a small hotel, a resort or a multi-property hospitality group without separate codebases.
Enable revenue growth through configurable subscriptions, onboarding fees, add-ons and renewals.
Give authorized managers visibility into operational performance, stock movements, cash and financial records.
Support reliable work in Ethiopian operating conditions: cPanel-compatible deployment, LAN continuity, local currency, tenant-managed English/Amharic translations, and configurable local payment/tax processes.
Protect customer data, maintain auditable transactions and allow safe incremental releases.
1.2 Scope and boundaries
In scope
Out of scope / dependency
Hotel PMS, room inventory, bookings, folios and housekeeping
Automated distribution to external booking channels requires supported provider contracts/APIs.
Restaurant POS, kitchen routing, table service, takeaway and delivery dispatch
Operating a delivery fleet marketplace or processing raw payment card credentials is not required.
Inventory, recipes, procurement, basic financial subledgers, reporting and exports
Full statutory accounting, certified fiscal hardware and payroll filing require local validation; integrate or add after approval.
Tenant/cross-property administration, plans, configurable workflows, CMS and public guest portal
Arbitrary code execution or unrestricted SQL through admin is prohibited.
Web and installable PWA; printer/payment adapter interfaces
Managed LAN edge software and supported printer/device adapters are in scope; hardware procurement, SIM/SMS sender approval, acquiring contracts and government certification are separate work.
 
1.3 Definitions
Tenant = an independent customer organization and logical security boundary. Property = a hotel/resort or operational site. Outlet = a restaurant, bar, café or sales point, optionally attached to a property. PMS = property management system; POS = point of sale; KDS = kitchen display system; folio = guest account for charges, payments and adjustments; business date = property’s accounting day, distinct from the device date. PWA = progressive web app; RBAC = role-based access control; ADR = average daily room rate; RevPAR = revenue per available room.
2. Commercial model and entitlement management
The following packages are proposals; room, outlet, property, user, concurrent active workstation, enrolled POS/KDS device, edge site, storage, transaction and support limits must be editable through the platform console. Do not hard-code package names or permanent feature memberships.
Package
Included capabilities
Typical buyer
Restaurant Lite
POS, basic menus, table/takeaway, cashier, stock and sales reports
Small café/restaurant
Restaurant Pro
Lite plus KDS, recipe costing, purchasing, promotions, loyalty and deeper reports
Busy restaurant/bar
Hotel Essential
PMS, reservations, front desk, folios, cleaning and basic reports
Guesthouse/small hotel
Hotel Pro
Essential plus POS, KDS, inventory, procurement, events and financial controls
Full-service hotel/resort
Enterprise
All enabled modules, multiple properties, group reports, integrations, advanced controls and contracted SLA
Hospitality group
 
2.1 Subscription lifecycle and pricing configuration
Subscription states: trial → active → grace → restricted → suspended → canceled/expired; reactivation requires valid entitlement. Platform administrator configures transitions, billing periods, currency, proration policy, taxes, discounts, trials and renewal reminders.
Offer monthly, quarterly or annual subscriptions plus optional onboarding, training, hardware, managed edge, integration, extra-property, device-capacity and support fees. Chapa hosted checkout collects the payable invoice in ETB into Betanor’s merchant account. Renewal invoices and payment links are the baseline; automatic charging requires confirmed merchant/provider functionality. Price values are not specified; validate willingness to pay and operating cost before publishing.
Enforce limits on the server, not only the UI. Add-on entitlements can extend plan features and limits by effective dates. A downgrade must not delete data; block new excess resource creation, flag remediations, and keep authorized export access during contractual grace periods.
Betanor invoices, receipts and Chapa subscription payment history belong to the platform billing domain. Hotels/restaurant guest invoices, sales and guest payment accounts are separate. Never expose Betanor’s Chapa credentials to tenants or route tenant customer revenue into Betanor’s subscription account; a separately contracted merchant integration is optional.
A tenant retains its records on termination according to contract and law, with export, scheduled deletion, backups expiry, and written confirmation. Verify service access and data portability before suspension.
2.2 Capacity monetization and commercial controls
Use a feature catalog plus a capacity meter engine. A base plan grants feature entitlements and configurable quotas; paid add-ons increase capacity by units or grant functions for a defined billing interval. Store versioned price books, currency, effective dates, tier breakdowns, grace policy, overrides, and invoice line snapshots. An admin can define a new business level without code or deployment.
Capacity dimension
Enforcement and upgrade behavior
Properties, outlets and rooms
Hard limit on creating/activating new units; retain existing historical data; show quota usage and upgrade action.
Active staff and devices
Defined active users, enrolled terminals, kitchen displays, printer bridges and edge sites; count unique registered or active units rather than login attempts. Define which device categories are billed.
Transaction volume and storage
Choose configurable hard/soft thresholds per billing interval, with clear measurement and reset policy. Never interrupt an in-progress paid order; warn and offer upgrade; do not double count retries/refunds.
Enabled modules and integrations
Feature flags by subscription version plus purchased add-ons; enforce at API, worker and edge. Local LAN availability may be an add-on or bundled entitlement.
Support, training and setup
One-time setup/device installation or recurring SLA/support fee; manual invoice or Chapa hosted checkout as appropriate.
Usage-based upgrade
Display current use, available units, estimated new price, effective date, proration/credit policy and approval before issuing payment invoice. Activate only verified paid entitlement.
 
Example capacity templates (illustrative only): Micro restaurant, 1 outlet / 2 POS devices; Standard restaurant, 1 outlet / 5 devices; Small hotel, 1 property / 30 rooms / 3 POS devices; Full-service hotel, 1 property / 100 rooms / 8 devices; Enterprise, negotiated property/room/device capacity. Exact thresholds and ETB fees remain owner-configurable. Support monthly and annual price books, promotions, trial conversion, add-ons, receipts and renewals. Meter events must be idempotent and visible in admin.
3. Users, permission model and tenant hierarchy
Role
Typical responsibilities / access
Platform super admin
Tenant provisioning, plans, support configuration, releases and platform health; no automatic unrestricted guest data browsing.
Platform billing/support
Billing or assigned support scope only; separate permissions; time-bound approved support access.
Tenant owner/admin
Tenant branding, property/outlet settings, users, roles, reports, templates, approval rules and subscriptions.
Property / outlet manager
Assigned property/outlet operational dashboards, approvals, shift review, exception handling.
Front desk / reservation agent
Availability, reservations, guests, check-in, folios, check-out within assigned property.
Waiter / cashier
Assigned outlet tables, orders and permitted discounts/refunds. Cashier opens/closes own shift.
Kitchen / bar staff
Assigned station queue, preparation status and item availability; no financial edit rights.
Housekeeper / maintenance
Assigned rooms/tasks/assets, status updates and inspection; limited guest details.
Storekeeper / procurement
Stock, purchase requests, receiving, transfers; approval segregation.
Finance / accountant
Financial postings, reconciliation, receivables/payables, locked periods and exports; separate refund authority.
HR / auditor
Staff scheduling or read-only scoped audit and reporting; no unnecessary guest information.
Guest / public customer
Own booking, confirmations, digital menu, status, feedback; no staff console access.
 
3.1 Access enforcement
Identity is global, but an explicit active tenant membership determines access. Users may have separate memberships and role assignments per tenant, property and outlet. Resolve scope on the server from a verified membership; never trust a tenant ID or role sent by the browser. Deny by default. Parameterize permissions by resource and action; enforce across UI routes, Livewire actions, API, background jobs, exports, reports, event polling/subscriptions and files. Service accounts have narrowly scoped permissions and rotate credentials.
Privilege separation: a cashier cannot approve their own refund above policy; stock request and approval can require different actors; finance period reopening requires a reason and distinct approver; platform support is time-boxed, reason-coded and audited. Owner access does not bypass transaction controls.
4. User experience and navigation
4.1 Interfaces and usability
Interface
Design and minimum behaviors
Platform admin console
Tenant directory, onboarding, plans, subscriptions, global settings, templates, feature flags, support, audit and health. Independent route and permission guards.
Tenant management portal
Overview, hotel, restaurant, inventory, procurement, finance, people, analytics, integrations and settings. Fixed hierarchical sidebar; collapsing groups; filters by authorized property and date; global search.
Hotel front desk
Room rack/status board, date-range availability, quick reservation, arrivals/departures, check-in, folio and check-out. Clear occupancy/cleanliness labels not color alone.
Restaurant POS
Touch-first menu/search, favorites, table/floor map, cart, order total, send to kitchen, payment and receipt. Short keyboard shortcuts and large touch targets; use confirmation for voids.
Kitchen/housekeeping
Station-specific task cards, elapsed time, clear status actions, audible alert toggle, assigned task filters.
Public guest pages
Mobile-responsive booking, availability, rates, terms, confirmation, digital menu, feedback and accessible contact details.
Manager PWA
Responsive dashboards, approval inbox, alerts, task list; online/offline indicator and explicit sync state.
 
Use an original visual system with a neutral background and tenant-selectable brand colors/logo, high contrast, consistent status chips and clear primary actions. Avoid decorative copy, empty demo widgets, and overloaded dashboards. Use loading skeletons, inline validation, recoverable errors, clear empty states, accessible labels, pagination and preserved filters. Include English and Amharic from launch, with tenant-admin validated database-backed translations, clear language switcher, Unicode Ethiopic typography, locale preferences and safe translation fallback. Offer keyboard navigation and a minimum 44×44 CSS-pixel touch target where practical.
4.2 Core task outcomes
A trained cashier should be able to create a typical three-item order and tender it in under 45 seconds, and a receptionist should complete a standard check-in for an existing reservation in under two minutes under pilot conditions. Measure with representative staff and devices rather than claiming performance before pilot testing.
5. Functional requirements
Each requirement uses “shall” to define testable behavior. Module availability is governed by plan, scope and explicit permissions. P0 = first commercial release core; P1 = expansion; P2 = advanced/partner-dependent. The roadmap in section 11 assigns phases; security and financial integrity are P0 in every phase.
5.1 Platform and subscriptions (PLT)
Platform management is separate from tenant operations; subscriptions use required Chapa checkout.
ID
System shall…
Acceptance evidence
PLT-01
Create a tenant, legal/business profile, slug, timezone, currency, fiscal settings, first admin invite, initial property/outlet, plan and unique reserved-safe betanor.et subdomain via guided onboarding; prevent duplicate active slugs.
Provision two independent tenants with different brands; each receives its own invite.
PLT-02
Create, clone, edit, version and retire packages; set features, quota definitions, prices, trial durations, billing cycles, effective dates and add-ons.
Publish a new plan without deploy; existing subscribers keep their contracted version until migration.
PLT-03
Handle invoice/receipt generation, Chapa hosted checkout, verified payment, reminders, renewal, suspension, downgrade and reactivation; manual payment only as authorized fallback.
Unpaid trial restricts only configured functions; renewal restores proper entitlement without data loss.
PLT-04
Show tenant status, usage, billing history, plan changes, incidents and approved support sessions; filter/search/paginate lists.
Scoped support sees only authorized tenant; events appear in audit.
PLT-05
Provide controlled tenant export, archival, offboarding and deletion schedule with dual confirmation and retention checks.
Canceled tenant export is tenant-scoped; deletion job honors holds.
PLT-06
Control feature rollout by tenant, package, environment and release cohort; maintain kill switches and rollback.
Enable pilot-only feature; disabled tenant cannot invoke its API.
PLT-07
Provide platform operational metrics: tenant count, active/trial users, recurring revenue estimates, renewals, failed payments, error rate and service status.
Metrics reconcile with witnessed subscriptions and operational events.
PLT-08
Define feature bundles, metered dimensions, limits, price books, billing periods, capacity add-ons, overrides, trial/grace rules and soft warning thresholds in admin; apply changes at effective dates.
Create new Business Level and device add-on without deploy; historical invoice valid.
PLT-09
Show tenant use vs limits for rooms, property/outlets, staff, POS/KDS/edge/device slots, transaction volume and storage; issue warnings and upgrade quote.
Same event replay counts once; upgrade raises quota only after payment or approved override.
PLT-10
Automate tenant domain registration, verification, HTTPS readiness, active/suspended status and route tests. Reserve platform/existing hostnames; support approved slug rename and redirect.
New tenant hostname routes only to correct tenant; unknown/disabled host safely rejects.
PLT-11
Manage edge site health, device inventory, certificate enrollment, software version, last synchronization, entitlement expiry and offline grace visibility in central console.
Platform sees scoped operational status without accessing arbitrary guest data.
 
5.2 Tenant administration and configuration (ADM)
Tenant administrators manage their own organization in a controlled configuration system.
ID
System shall…
Acceptance evidence
ADM-01
Manage organization, properties, outlets, room types, departments, workstations, station printers, business hours, business dates, VAT/service charge rules, document sequences and currencies.
Create a second outlet; staff and sequence remain scope-specific.
ADM-02
Invite, deactivate and restore staff; assign custom roles with granular permissions and scope; enforce MFA policy.
Disabled user’s sessions are revoked; unauthorized API call denied.
ADM-03
Configure approval thresholds for discounts, voids, purchases, refunds, transfers and period reopenings with designated approvers, escalation and deadlines.
Refund above threshold queues approval; approver differs from requester where required.
ADM-04
Manage logo, colors, tenant default language and enabled locales, date/time formats, bilingual receipt and notification templates, link content, navigation order and entitled modules.
Publish branding and locale changes without source edit; prior version recoverable.
ADM-05
Manage configurable fields, reference lists, tags, reason codes, notification rules, dashboard cards, saved report filters and default views using typed schemas.
Field of invalid type rejected; saved filter cannot exceed user’s scope.
ADM-06
Stage, preview, validate, approve, publish and roll back config versions; log actor, reason and before/after differences; support draft vs live states.
Invalid tax rule cannot publish; published config change logged and effective-dated.
ADM-07
Provide bulk CSV import with field mapping, dry run, duplicate warnings, row validation, rejection report and import audit; export scoped data.
Invalid import retains valid preview and commits only after confirmation.
 
5.3 Hotel PMS and reservations (PMS)
Room availability is calculated against live reservations and inventory, not only room housekeeping status.
ID
System shall…
Acceptance evidence
PMS-01
Manage buildings, floors, room types, individual rooms, beds/capacity, amenities, out-of-order periods and assignable inventory.
Out-of-order room cannot be booked for its blocked dates.
PMS-02
Display room rack and date-range availability; filter by room type/property and statuses. Show arrivals, departures, stayovers, no-shows and unassigned bookings.
Changing booking updates availability in both calendar and front desk.
PMS-03
Create direct, walk-in, corporate, group and channel-origin reservations with guest details, arrival/departure, occupancy, source, rate, deposit, notes and confirmation number.
Reservation captures quoted rate and taxes; concurrency prevents double booking.
PMS-04
Manage rate plans, seasonal/date-based rates, occupancy pricing, discounts, restrictions, minimum stay, cancellation and no-show policies; quote and snapshot accepted terms.
Overlapping rate rule follows defined precedence; original confirmation remains reproducible.
PMS-05
Support cancellable holds with expiry, confirmation, change dates/room type, cancel, no-show, waitlist, split/group room allocation and deposit tracking.
Expired holds release inventory; cancellation applies configured fee with approval where required.
PMS-06
Check in with verified identity fields, consent/registration as configured, assigned ready room, deposit or guarantee status, check-in timestamp and key handover status.
Dirty room triggers warning and authorized override only; room occupancy changes atomically.
PMS-07
Process room move, early check-in, late checkout, stay extension, accompanying guests, extra bed, and linked folios; maintain history.
Extension fails cleanly where conflicting booking exists.
PMS-08
Create guest folios with nightly room charges, service charges, POS postings, deposits, discounts, adjustments, taxes, payments, group/corporate allocations and itemized invoice.
Room charge sent from POS posts once to open authorized folio.
PMS-09
Check out after calculating balance, resolving deposits, posting permitted transfer/corporate credit and issuing invoice/receipt; mark room dirty.
Settled checkout closes folio, retains immutable history, creates cleaning task.
PMS-10
Run hotel night audit by business date: verify shifts, missing rates, arrivals/no-shows, departure exceptions, post nightly charges once, reconcile, close and roll business date.
Re-running same audit adds no duplicate charge; exceptions block or require approval.
PMS-11
Support corporate accounts, negotiated rates, group reservations, rooming lists, deposits, consolidated invoices and credit limits.
Group invoice reconciles to linked folios without duplicate revenue.
PMS-12
Generate guest registers, arrivals/departures, occupancy by room type, rate and revenue reports with scoped exports.
Occupancy numerator/denominator matches test reservations and blocked-room policy.
 
5.4 Restaurant and bar POS (POS)
POS is optimized for rapid service, transparent order history and reliable money handling.
ID
System shall…
Acceptance evidence
POS-01
Manage floor plans, tables, sections, stations, seating capacity and statuses; provide dine-in, takeaway, delivery and counter-sale order modes.
Open table shows active order; multiple outlets remain isolated.
POS-02
Configure categories, menu items, sizes, combos, variants, modifiers, tax class, allergens, photos, availability, prices and outlet schedules.
Unavailable item disabled; price snapshot retained on existing order.
POS-03
Create/open orders, add items/modifiers, notes, guests, covers, quantity and course; support transfer, merge and split checks/items while preserving provenance.
Split/merge conserves quantities, net values, tax totals and assigned payments.
POS-04
Send new or amended order lines to assigned kitchen/bar stations; print or display tickets, with distinct change/cancel notices.
New KDS ticket appears once; modified sent item produces update history.
POS-05
Permit discounts, service charge, complimentary items, voids, returns and refunds according to role/threshold/reason; retain originals and reversal transactions.
Unauthorized discount blocked; approved void creates audit and kitchen notification.
POS-06
Calculate item and order tax, rounding, service charge and discounts using published rule snapshots; display full payable amount before payment.
Totals match deterministic test vectors for inclusive/exclusive tax and split tender.
POS-07
Support cash, card reference, mobile payment, bank transfer, room charge and authorized customer credit; split tender and payment confirmation; issue itemized receipts.
Duplicate callback never doubles payment; pending digital tender not treated as paid.
POS-08
Open cashier shift with float; record cash-ins/outs, payments, refunds, expected vs counted closing amounts and variance approval; print shift report.
Cash shift reconciles to transaction ledger; variance cannot be silently edited.
POS-09
Handle order statuses, history, searching, reprinting with copy marking, suspended orders and authorized reopening where not financially closed.
Reprint is not new sale; closed paid bill only adjusted through controlled refund.
POS-10
Manage restaurant table reservations, guest contacts, deposit, arrival status and no-show; optionally link to public reservation page.
Two concurrent reservations cannot exceed capacity rules.
POS-11
Provide delivery/takeaway pickup windows, customer details, delivery fees, dispatch assignment, status and proof/reference; no raw card capture.
Order status tracked from preparation to handover.
POS-12
Support provisionally queued cash tickets on approved devices in cloud-only mode. For hybrid sites, shared LAN edge processes authorized local POS/KDS/cash operations without WAN using single-writer authority and durable sync.
Multiple LAN terminals see same local order; reconnect retry creates one cloud order.
 
5.5 Kitchen display and food costing (KDS)
Stations see only their relevant work and cannot alter financial totals.
ID
System shall…
Acceptance evidence
KDS-01
Route items by category/item/station, show ticket age, course, priority, modifiers, notes and order type; update New → Accepted → Preparing → Ready → Served/Collected.
Kitchen and bar receive correct distinct tickets.
KDS-02
Allow expedite, delayed-ticket alerts, recall, partial readiness and supervisor reroute; record timestamp and actor for each transition.
Delayed alerts trigger at configured elapsed time; recall retains history.
KDS-03
Support kitchen receipt printer routing, retry, duplicate identification, print queue/errors and manager reprint.
Print failure visible; successful and retry attempts retain ticket identifier.
KDS-04
Define recipes and subrecipes, ingredient quantities, unit conversion, portion size, yield, preparation loss and versioned effective dates.
Recipe cost calculates from defined stock cost method and conversion.
KDS-05
Consume recipe stock at accepted configured event (e.g., finalized sale); process voids/waste through controlled compensating stock movements.
Selling 2 portions consumes expected quantities once; post-production void records waste rather than blindly restocking.
 
5.6 Inventory and stores (INV)
Stock is a movement ledger with computed balances, rather than mutable quantity fields alone.
ID
System shall…
Acceptance evidence
INV-01
Manage item SKUs, categories, base/purchase/sale units, conversions, batch/lot, expiration, location/bin, supplier codes, minimum/maximum and cost method.
Item measures support purchase-to-recipe conversion; incompatible units fail.
INV-02
Record goods receipts, consumption, transfers, count adjustments, returns, waste, opening balance and damaged/expired stock with references.
Every balance change links to signed movement and actor.
INV-03
Provide stock cards, on-hand/available quantities, inventory valuation, reorder alerts, expiry/FEFO picking recommendations and low-stock warnings.
Expired stock flagged; ledger reconciles to on-hand.
INV-04
Support transfer request, approval, dispatch, in-transit and receiving; track partial shipments and discrepancies.
Receiving cannot exceed remaining quantity without authorized discrepancy process.
INV-05
Perform physical counts with blind count option, variance review, approval, effective date and reconciled adjustments.
Unapproved count does not alter stock; approved difference posts once.
INV-06
Allow configurable negative-stock prevention/exception, cost and adjustments per outlet; report item/branch trends.
Unauthorized negative issue blocked or exception escalated per policy.
INV-07
Track buffet/prep production, ingredient issue, output and actual waste with batch references for advanced food operations.
Production input/output reconciles with linked movements.
 
5.7 Procurement and supplier management (PRC)
Purchasing is approval-driven and tied to receiving and accounts payable.
ID
System shall…
Acceptance evidence
PRC-01
Maintain supplier profiles, contacts, products, quotes, terms, compliance documents, bank details with restricted access, and performance history.
Approved supplier available for PO; bank details access limited.
PRC-02
Create purchase request from manual need, low stock or forecast; request approval by threshold/department; support rejection and revision.
Requester receives explicit status and reason.
PRC-03
Generate RFQ/quote comparison, purchase order, partial delivery and cancellation; preserve pricing, tax, currency and approval history.
Approved PO can be received only up to remaining quantity subject to policy.
PRC-04
Receive goods/services, inspect quantities/quality, record batch/expiry, shortages, overages and supplier returns; post stock once.
Receipt produces matching inventory movements and supplier record.
PRC-05
Capture supplier invoice, perform PO/receipt/invoice match with tolerances, send discrepancies for review, create payable and register payment reference.
Duplicate supplier invoice blocked/flagged; payable reconciles.
PRC-06
Report spend by supplier/category/property, lead time, fulfillment and outstanding purchase orders; support export.
Report filters respect purchasing scope.
 
5.8 Housekeeping and maintenance (OPS)
Room occupancy and cleanliness are separate dimensions; housekeeping never alters the guest balance.
ID
System shall…
Acceptance evidence
OPS-01
Track rooms as clean, dirty, cleaning, inspected or blocked for housekeeping and as vacant/occupied separately; automatically create checkout cleaning tasks.
Checkout marks dirty; cleaning completion does not change occupancy.
OPS-02
Assign tasks by floor/shift/priority; staff update task status, checklist, time and notes; supervisor inspects and releases room.
Room is sellable/check-in-ready only under configured readiness policy.
OPS-03
Track linen, amenities, minibar consumption and lost-and-found with controlled guest folio posting where approved.
Minibar posting links item and folio; lost item has custody history.
OPS-04
Register assets, maintenance schedules, failure tickets, due dates, assignments, cost and service history; block rooms/equipment when required.
Maintenance block reduces availability for the interval and is visible to front desk.
OPS-05
Provide manager room turnaround and maintenance backlog dashboard, alerts and handover log.
Overdue tasks appear for appropriate property only.
 
5.9 Finance, cashier and control (FIN)
Operational subledgers must be correct and exportable. Full accounting is an optional governed extension.
ID
System shall…
Acceptance evidence
FIN-01
Maintain configured revenue/expense categories, cash/bank/mobile clearing accounts, tax mappings, cost centers and chart-of-accounts export mapping.
POS and PMS transactions reconcile to mapped report accounts.
FIN-02
Generate invoices, receipts, credit notes, payment allocations, deposits and documented refunds; assign scope-specific unique sequences and copy markers.
Original invoice immutable; credit note references it and reverses correct amount.
FIN-03
Record expenses, supplier payable, corporate receivable, petty cash, due dates, payment schedules and attachments; enforce approval controls.
Aging report agrees with open invoices and payments.
FIN-04
Post money transactions using balanced debit/credit journal entries or equivalent balanced subledger design, immutable posted records, correction/reversal entries and source references.
Every posted journal balances; same transaction ID cannot post twice.
FIN-05
Reconcile cashier shifts, deposits, payment provider clearing, bank statements and cash variance with reviewer sign-off.
Unmatched settlement remains outstanding, not silently written off.
FIN-06
Manage property business dates, reporting periods, lock/close and exceptional reopen with reason and audit; prohibit backdated unauthorized postings.
Locked period API rejects edits; reversal follows approved period policy.
FIN-07
Offer daily revenue, payment mix, cash flow summary, expense, tax summary, AR/AP aging, gross margin and operational profit reports; export CSV/XLSX/PDF as authorized.
Report sums match subledger for test transactions.
FIN-08
Configure tax inclusion/exclusion, rates, rounding, service charge, discount ordering, exemptions and fiscal receipt adapter; apply jurisdiction-specific validated settings.
Test inclusive/exclusive taxes and historical snapshots; no claim of certification until verified.
FIN-09
Optional full GL, trial balance, P&L, balance sheet and accounting integration; validate posting policy, currency treatment and statutory requirements with accountant.
Pilot accountant reconciles exported postings and signs off before full accounting claim.
 
5.10 CRM, events, staff and engagement (CRM)
Customer and employee information is scoped to legitimate operational purposes.
ID
System shall…
Acceptance evidence
CRM-01
Maintain guest/customer profiles, contacts, stay/order history, preference and consent flags, loyalty balances and duplicate merge with audit.
No cross-tenant customer search; merge preserves transaction references.
CRM-02
Configure loyalty earn/redeem rules, expiry, coupons, promotions with limits, blackout dates and approval; log balance events.
Reward cannot redeem more than allowed; expired coupon rejected.
CRM-03
Capture feedback, ratings, complaints, response owner and resolution; send opted-in transactional/promotional notifications separately.
Opt-out suppresses marketing but preserves permissible service notices.
CRM-04
Book halls/events/catering with date/time, capacity, setup, package, guest count, quotation, deposit, event order, resources and invoice.
Conflicting venue reservations denied; accepted quote and deposits traceable.
CRM-05
Manage staff records, departments, shift rosters, attendance, leave requests, tasks and performance operational summaries; restrict personal details.
Manager sees assigned staff; leave approval and shift history audited.
CRM-06
Provide optional payroll export/integration with approved local payroll policy; restrict sensitive payroll data; no statutory payroll claims until validated.
Authorized payroll export excludes unrelated employee fields.
 
5.11 Public booking, content and communications (WEB)
The public site and guest portal are configurable templates; content publishing is a safe admin action.
ID
System shall…
Acceptance evidence
WEB-01
Publish responsive tenant-branded property pages, room descriptions/photos, dining menus, amenities, location/contact, policies, FAQs and SEO metadata using structured blocks.
Tenant admin stages/preview/publishes pages; another tenant cannot edit them.
WEB-02
Offer date-based availability and rate quote, guest validation, booking hold, deposit/payment option, confirmation and cancellation according to terms.
Public booking uses same inventory transaction as front desk; no overbooking.
WEB-03
Offer public restaurant menu and QR codes scoped to outlet/table; optional order/reservation flow with guest order status.
QR resolves correct outlet; expired/invalid access token rejected.
WEB-04
Manage reusable templates, images, translations, slugs, links, banner notices, content versions and scheduled publishing; sanitize uploads and rich text.
Rollback restores earlier content; executable HTML/script rejected.
WEB-05
Send transactional confirmations, invoices, reminders, alerts and configurable opt-in campaigns via queued email/SMS/provider adapters; track delivery and retries.
Duplicate event sends at most one intended notification per channel/template.
WEB-06
Provide guest self-service for own bookings, digital receipts, feedback and limited profile updates using authenticated session or expiring verified link.
Guest cannot access another reservation by changing URL ID.
 
5.12 Analytics, files and operational support (RPT)
Metrics must share defined dimensions and respect the same scope as transaction screens.
ID
System shall…
Acceptance evidence
RPT-01
Show scoped dashboards for arrivals/departures, occupancy, ADR, RevPAR, revenue, table turnover, average check, food cost, cash variance and stock alerts.
Metrics reconcile to test dataset with documented date basis.
RPT-02
Filter reports by property, outlet, period, department, payment type, booking source and user permission; save views and scheduled reports.
Exported rows cannot exceed user scope or selected filters.
RPT-03
Provide asynchronous export jobs for large CSV/XLSX/PDF reports, progress, expiring download URL and audit.
Large report does not block POS; expired link inaccessible.
RPT-04
Manage attachment upload/storage, file size/type limits, malware scan, retention and signed access per tenant; include basic accessibility metadata.
Cross-tenant direct download denied; suspicious upload quarantined.
RPT-05
Provide admin-configured in-app help, role-based onboarding checklist, support ticket, status history and searchable knowledge articles.
New user can complete configured guide; support assigned to authorized tenant.
RPT-06
Track important operational and administrative events in searchable append-only audit records; export to authorized auditor with sensitive fields protected.
Audit shows who, when, where, action, before/after and reason.
 
5.13 Chapa billing and subscription payment (BIL)
Chapa is the required Betanor merchant gateway for software subscription purchases and renewals.
ID
System shall…
Acceptance evidence
BIL-01
Generate server-side invoice for plan/version, period, capacity add-ons, discount, tax if applicable and ETB amount; assign immutable invoice ID and unique Chapa transaction reference per payment attempt.
Checkout amount taken from stored invoice, not client input.
BIL-02
Call Chapa transaction initialization on backend using secret-manager credential; send required approved fields, callback and return URLs; redirect customer to hosted checkout link.
Test-mode checkout link issued; secret never appears in browser or logs.
BIL-03
Receive Chapa callback/webhook at public central billing endpoint; verify configured signature/authentication and enqueue durably, reject malformed/unauthorized events; call verification API from server.
Forged event fails; legitimate event triggers verification regardless of browser return.
BIL-04
Compare verified gateway status, transaction reference, expected ETB amount/currency and target invoice, and any provider-supported identity checks. Mismatches go to review; pending/failed never activates plan.
Wrong amount/reference rejected; verified matching success activates correct tenant once.
BIL-05
Atomically record successful payment allocation, issue Betanor receipt, set new contracted plan/quotas/valid-through, update edge entitlement and send confirmation. Use unique source keys and outbox.
Duplicate callbacks/returns and simultaneous verification create one activation and receipt.
BIL-06
Support checkout cancellation/timeout, retry with new reference, renewal invoice generation, reminder schedule, grace, restricted access and verified reactivation. Do not store card details.
Failed or abandoned attempt leaves balance open; paid renewal extends correct period.
BIL-07
Provide tenant billing dashboard and central merchant reconciliation: invoices, attempts, provider reference, paid status, settlement match, variance, receipt and authorized refunds/reversals. Never delete events.
Manual reconciliation reviewed; refund/chargeback does not produce arbitrary access reset.
BIL-08
Manage test/live mode, non-secret provider parameters, callback status, test-only fixtures, and credential reference/rotation in secure administration. Real automatic recurring charges only if merchant support validated.
Sandbox tests have no live charges; live keys absent from frontend and edge.
BIL-09
Keep Betanor merchant subscription billing separate from tenant POS/PMS guest payments and ledgers; optional tenant merchant adapters use separately secured credentials and contracts.
Tenant operator cannot inspect Betanor merchant credential or another tenant payment.
 
5.14 Tenant subdomains and onboarding (DOM)
A verified host maps to one stable tenant ID. Hostname is a routing hint, never the sole access authorization.
ID
System shall…
Acceptance evidence
DOM-01
Use configurable root domain betanor.et, reserved admin/billing/service names and tenant slug registry with strict format, uniqueness and reserved names. Validate any custom hostname before binding.
Duplicate/reserved or unverified hostname rejected.
DOM-02
Provision routes through wildcard DNS or provider-managed records and TLS as approved. Track requested, DNS pending, certificate pending, active, failed, retired states in onboarding dashboard.
Tenant receives HTTPS URL after readiness check; failed provisioning retriable.
DOM-03
Resolve canonical host to tenant server-side, check membership and entitlement, restrict CORS/cookie scope, reject unrecognized Host and untrusted forwarding header.
Host manipulation does not cross tenant boundary; sibling subdomain session not automatically shared.
DOM-04
Support tenant slug change, controlled redirects, certificate renewal, deactivation, and custom domains if verified. Maintain permanent tenant ID and historical links/records.
Rename does not move data or bypass access.
DOM-05
For LAN mode, enroll a site-specific edge hostname and trusted certificate; configure local network name resolution or approved local HTTPS access. Do not publish LAN IP as public tenant hostname.
WAN unavailable, approved LAN devices still resolve trusted local endpoint.
 
5.15 LAN edge and devices (EDGE)
Hybrid operation is an explicit configurable paid or bundled capability. Maintain one authoritative writer for each local operational stream.
ID
System shall…
Acceptance evidence
EDGE-01
Provide managed installable edge service for approved property/outlet on suitable Windows/Linux host or appliance, durable local DB/queue, HTTPS LAN UI/API, and enrollment tied to tenant/site/device certificate.
Install at two sites, enroll independently; mismatched certificate denied.
EDGE-02
Allow LAN staff POS terminals, tablets, handheld ordering, kiosk, kitchen displays and local printers to communicate with edge over local Wi-Fi/Ethernet without public internet.
Disconnect WAN while LAN available; terminals create/send/serve/cash-close order and print.
EDGE-03
Route new/local orders, KDS events, receipts, table status, cashier shift and allowed stock movements to edge writer for configured hybrid outlet; cloud is synced copy for that stream. No independent competing cloud writers.
Concurrent two-device orders safely share state; cloud write to edge-owned stream routed/rejected.
EDGE-04
Persist atomic local events with tenant/site/device UUID, sequence, schema version, time, actor, signature as needed, idempotency key and sync state. Reconnect via authenticated outbound encrypted channel; process ordered events and deduplicate.
Disconnect/restart/reconnect preserves queue and produces one cloud posting per event.
EDGE-05
Sync authorized menu/rates/config/roles and signed time-limited entitlement from cloud to local edge. Verify expiry, use bounded grace, preserve data and safe order completion while restricting new operations after grace; no local billing bypass.
Tampered/expired lease rejected; active open order can settle under policy; paid renewal refreshes lease.
EDGE-06
Restrict cloud-dependent actions during WAN outage: Chapa confirmation/refunds, subscription activation, online booking or cross-property allocation, sensitive admin changes and final central reports. Hotel local room allocation only with exclusively delegated inventory and tested conflict control; otherwise provisional.
Outage cannot oversell room or mark Chapa paid; clear availability banner.
EDGE-07
Support transaction reconciliation and conflict quarantine, local and central audit, last-sync timestamp, queue count, errors, retry, operator instructions and approved reprocessing. Never silently discard a sale.
Injected conflict produces review item; ledger reconciles after replay.
EDGE-08
Provide printer mapping by tenant/site/outlet/station, network IP/port or secure USB bridge with model/protocol capabilities, receipt width, character set, logo, copies and print-test action.
Admin adds supported printer without source edit; kitchen and bar route correctly.
EDGE-09
Support kitchen and receipt network thermal printers, ESC/POS-compatible models via validated adapter, USB printing via enrolled local agent, browser print fallback, print queue, retry/reprint with copy markers and explicit fault display.
Physical printer unplug/reconnect gracefully retries; no duplicate sale.
EDGE-10
Manage order-machine/workstation enrollment for touchscreen POS, waiter mobile/handheld, kiosk, KDS, optional barcode scanner/cash drawer using tested interfaces. Assign roles/stations and revoke device keys.
Unauthorized device cannot access LAN API; device limit enforced.
EDGE-11
Provide edge health, disk usage, local backup, certificate rotation, signed update, rollback, encrypted storage/backup options, least privilege, service auto-restart, and support diagnostics. Do not expose local port to public Internet.
Restart recovers orders; updater verifies signature; revoked site cannot sync.
EDGE-12
Offer cloud-only mode where approved devices queue provisional offline cash tickets and reconnect. If edge fails, show status and follow documented recovery/failover; do not make independent cloud/local writes without authority transfer.
Edge crash test retains durable orders, no split-brain in failover.
 
5.16 English and Amharic localization (LOC)
Multilingual operation is mandatory, with independently saved and versioned tenant translations. Betanor maintains a reviewed base catalog; each tenant can override permitted display strings without editing source.
ID
System shall…
Acceptance evidence
LOC-01
Ship complete English (en) and Amharic (am) base interface catalogs for all enabled modules, including admin, public/guest, POS/KDS, messages, validations, menus and reports. Use stable keys, not translated identifiers.
Switch language; all core screens display reviewed localized labels and no raw keys.
LOC-02
Tenant admin sets default locale, visible guest locales and default receipt/report language at organization or permitted outlet level; staff may choose personal language saved to membership profile, independently of tenant default.
Tenant A default Amharic, Tenant B English; user preference persists after login.
LOC-03
Provide role-gated Translation Management UI with module/category, key, English text, Amharic text, base value, tenant override, missing status, search/filter, edit/reset and preview.
Tenant admin saves one label; correct tenant and locale render without deployment.
LOC-04
Store tenant overrides in scoped relational translations and versions keyed by tenant, locale and stable catalog key. Draft/review/publish effective version, history, audit, rollback; do not modify global base or other tenants.
Publishing A override leaves B/base unchanged; rollback restores earlier published version.
LOC-05
Resolve language deterministically: valid user/guest selection, else tenant/outlet default, then platform default. Resolve text: matching published tenant override, matching base language, approved fallback base English. Flag missing strings for review; never borrow another tenant’s translation.
Missing Amharic override falls back safely; switching tenants shows only own translations.
LOC-06
Manage localized structured content such as rooms, menus, variants/modifiers/allergens, pages, categories, help, event descriptions, QR menus and receipt/footer in paired English/Amharic fields; allow independent localized draft/publish as policy permits.
Public Amharic page and QR menu use approved matching content and no cross-tenant lookup.
LOC-07
Maintain bilingual notification/email/SMS/Telegram templates, placeholders, subjects and receipts; validate required placeholders, reject executable code and sanitize rich text. Preserve issued invoice values, translation/template version and original output for reproducible reprint.
Invalid placeholder rejected; Amharic receipt uses same totals/reference as English.
LOC-08
Support UTF-8 CSV import/export for permitted translation keys/content with dry-run mapping, duplicate/missing/malformed reports, review and explicit publish; restrict export/import to selected tenant and locale.
Import Amharic text, preview and publish; unknown/protected key rejected.
LOC-09
Use utf8mb4 storage and Unicode-capable UI/PDF fonts with Ethiopic glyphs, searchable/filterable multilingual text, accessible language attributes and layouts at real string lengths; preserve exact monetary values and canonical codes.
Amharic names store, retrieve, search and print legibly; no garbled glyphs or clipping.
LOC-10
Sync only published tenant translation/config versions to authorized LAN edge and devices with tenant/version/hash and atomic application; cache keyed by tenant/locale/version, invalidate on publish or switch; retain last valid offline language catalog.
Offline POS switches between cached approved languages; reconnect receives new version once.
LOC-11
Support printable English/Amharic KDS tickets, receipt/invoice/report PDFs and approved local printer modes. Test Ethiopic support on each supported printer; where unavailable, render supported raster/PDF print or clearly documented fallback, never claim unsupported glyphs.
Actual selected thermal printer or verified fallback renders readable Amharic and exact totals.
LOC-12
Provide platform base-catalog management for approved released keys and glossary, tenant visible coverage/missing report, tenant default reset and safe key migration. A tenant cannot edit executable code, internal identifiers, security rules or another tenant’s content.
Protected key override blocked; release preserves published tenant translation versions.
 
5.17 Shared-hosting system administration (HST)
Adopt the supplied ESPHO hosting pattern: single Laravel application, PHP/MySQL, database-backed services and per-minute scheduler. Hospitality LAN edge remains a separate local component.
ID
System shall…
Acceptance evidence
HST-01
Deploy core web application to ordinary compatible cPanel hosting or VPS using Laravel 13, supported PHP 8.3+, Blade/Livewire/Alpine.js/Tailwind, MariaDB/MySQL and standard HTTPS. No mandatory production Docker, Node.js server, Redis or long-running daemon.
Fresh staging install and core flows on compatible cPanel without those services.
HST-02
Configure domains/subdomains and TLS through approved cPanel/DNS mechanism, document root only Laravel public directory; place .env, vendor, source, storage and backups outside publicly served paths. Separate staging credentials and private file access.
Probes for .env, backup, logs and private uploads denied.
HST-03
Run database-backed queue, cache and sessions with scoped keys, durable jobs/outbox, bounded time/attempt/backoff, overlap locks and one per-minute cron entry executing Artisan scheduler; avoid daemons on shared hosting.
Scheduled test runs once; failed job visible; repeated scheduler avoids duplicate payment/posting.
HST-04
Prebuild CSS/JS assets off production host; supply Composer-compatible deployment artifact and migration/runbook, environment prerequisites, app key setup, cache, rollback and versioned release. Protect secrets and avoid destructive migrations.
Reproducible clean install and staged upgrade without resetting tenants.
HST-05
Provide authorized diagnostics: app/DB/cron heartbeat, job backlog/failures, payment reconciliation, sync status, disk/quotas, scheduled backups, latest restore test and safely bounded cache rebuild.
Missing cron observed; alert/recovery runbook demonstrated.
HST-06
Use short authorized polling (adaptive/backoff and last-event cursor) for near-real-time cloud POS/KDS or room changes on cPanel; optional realtime transport on supported VPS or edge only. Scope indexes, batch jobs and cap exports.
Cloud-only KDS works without WebSocket server; measured load and latency documented.
HST-07
Implement scheduled off-host encrypted backup/retention and restore validation; define cPanel-specific backup and recovery limits. Upgrade to VPS/managed infrastructure when pilot capacity, RPO/RTO, daemon requirements or SLA cannot be met.
Restore test meets actual contracted target; no claims of PITR without provider support.
HST-08
Allow optional secure SMTP, Telegram and in-app notification adapters with tenant/platform scopes, credential references, opt-in and delivery tracking; queue through bounded scheduler.
Notification retry deduplicates, tenant/channel settings respected.
 
6. Business rules and end-to-end workflows
6.1 State transitions
Domain
Allowed illustrative states and invariants
Reservation
Draft → Hold → Confirmed → Checked-in → Checked-out; Hold → Expired; Confirmed → Canceled/No-show. Room allocation overlap prevented; enforce availability on every change.
Room
Occupancy: vacant/occupied; cleanliness: dirty/cleaning/clean/inspected; serviceability: available/out-of-order. These are independent dimensions with readiness rules.
Order
Open → Sent → In preparation/Ready → Served → Billed → Paid/Closed; authorized void or partial cancellation before/after service follows explicit rules. Refund is separate compensating event.
Kitchen line
New → Accepted → Preparing → Ready → Served/Collected; Cancelled, recalled and rerouted recorded as history.
Payment
Initiated → Pending → Confirmed/Failed/Expired; Confirmed → Partial refund/Refunded or chargeback under provider rules. Revenue/receipt requires verified tender or approved credit.
Procurement
Draft → Submitted → Approved → Ordered → Partially received/Received → Matched → Closed; Rejected/Cancelled with reasons.
Approval
Pending → Approved/Rejected/Expired/Withdrawn; edits changing money or scope invalidate prior approval per policy.
Configuration
Draft → Validated → Approved (when required) → Published → Superseded; rollback creates new version.
Subscription
Trial → Active → Grace → Restricted/Suspended → Expired/Cancelled; authorized renewal may reactivate; no destructive downgrade.
 
6.2 Restaurant order-to-cash
Cashier opens shift → waiter chooses table or takeaway → adds menu items → server validates price and access → sends order and routes station tickets → kitchen updates readiness → waiter serves → cashier applies permitted discount and splits bill if needed → tender is recorded/verified → receipt is issued → ledger and recipe stock post exactly once → table cleared → shift counted and reconciled. Any after-payment correction is a linked reversal/refund, not a deletion.
6.3 Hotel booking-to-checkout
Search stay dates → hold or confirm inventory and snapshot rate → collect deposit if required → assign room → verify readiness and registration → check in → nightly room posting plus services and room-charge transfers → settle or approved credit → issue folio/invoice → checkout → housekeeping task → room release. Group bookings maintain separate allocations and consolidate only eligible charges.
6.4 Purchase-to-pay
Low stock/request → approval → RFQ/quote selection when required → approved PO → receiving and stock entry → three-way match with supplier invoice → discrepancy approval → accounts payable → payment → reconciliation. Financial and stock events are separately auditable but linked by source identifiers.
6.5 Calculation and consistency rules
Date intervals are half-open [arrival date, departure date) for conventional nightly stays. Room-specific allocations use exclusion constraints or equivalent concurrency-safe logic; type-level availability uses a transactionally checked allocation/stock ledger. No overbooking unless a deliberately enabled policy with explicit authorization is validated; default zero.
Payments and monetary amount calculations use integer minor units or database decimal types, not binary floating point. Store currency and exchange rate snapshot where enabled. Round according to configured jurisdiction and reconcile distributed tax/discount residuals deterministically.
Store timestamps in UTC and operational dates in the tenant/property timezone. Business date closes via controlled night-audit workflow. Do not infer business date from a device clock.
Snapshot price, recipe version, applied tax and discount rules on transaction records. Re-evaluate quotes only under clear expiration or amendment rules; never silently recalculate posted bills.
Use transaction boundaries, unique constraints and idempotency keys for reservations, finalizations, posting, payment callbacks, goods receipts, audit runs and offline replay. External calls cross a durable outbox or verified event ingestion boundary.
Occupancy = sold room nights / available room nights by defined block policy; ADR = room revenue / sold room nights; RevPAR = room revenue / available room nights. Define whether amounts exclude tax, complimentary stays or canceled bookings; guard zero denominators. Food cost % = cost of food consumed / net food revenue, with documented valuation method.
6.6 Controlled offline service
Cloud-only offline mode queues provisional cash tickets on approved devices. Hybrid mode delegates an explicit outlet stream to a local edge as sole operational writer, using a durable database and event journal. Shared local orders, cash receipts and KDS continue while the WAN is unavailable, then sync to cloud with idempotent source IDs. Do not allow competing writers during network partitions; central online booking and Chapa remain online-only, and new local hotel allocation requires exclusive inventory delegation or remains provisional. Never assume that LAN means Internet access. Display offline, lease/grace, queue and stale-data status. Secure local storage, limit retained personal information, use signed leases and device revocation, and implement supervisor reconciliation.
6.7 Subscription purchase, activation and renewal
Customer authenticates → chooses plan and capacity → server computes stored invoice → opens Chapa hosted checkout → central callback/webhook authenticates and requests server-side transaction verification → compare verified status/reference/amount/currency and invoice → atomic allocation and activation → issue receipt, notify customer, refresh edge lease → monitor renewal and settlement. Browser return is informational, never proof of payment. Reconcile missed callbacks via periodic verification of pending attempts; retries must not repeat entitlement extensions.
7. Data model and information ownership
Use production MySQL/MariaDB with transactional InnoDB tables, utf8mb4 storage, explicit keys, constraints, timestamps, actors and versions. Each tenant-owned record carries tenant_id or an enforced tenant-scoped parent, and composite tenant-aware foreign keys/unique keys protect relationships. Laravel tenant middleware, memberships, policies and scoped repositories enforce every read/write; use explicit scope for raw queries, jobs, cache, files and exports. MySQL/MariaDB has no PostgreSQL-style row-level security; never assume a global Eloquent scope alone is a security boundary. Use real MySQL/MariaDB tests, including concurrent room holds via transactional locks and unique room-night allocation safeguards. SQLite may assist local unit development but not substitute for production-engine integration tests.
Entity group
Representative entities and key relationships
Control plane
tenants, plans, plan_versions, feature_catalog, entitlements, subscription, billing_invoice, usage_meter, capacity_limit, price_book, billing_line, payment_attempt, provider_event, entitlement_lease, domains, edge_sites, device_enrollments, sync_events, support_session, rollout_flag.
Access
users, memberships, roles, permissions, role_assignments (property/outlet scope), invites, devices, sessions, audit_events.
Organization/CMS
properties, outlets, departments, stations, settings_versions, locales, base_translation_keys, base_translation_values, tenant_translation_versions/entries, localized_content, user_locale_preferences, custom_field_definitions, workflow_rules, content_pages/versions, translation_keys, templates, media.
Hotel
room_types, rooms, room_blocks, rate_plans, rate_rules, guests, reservations, room_allocations, stays, folios, folio_lines, night_audits, housekeeping_tasks.
Restaurant
menu_categories, menu_items, variants, modifiers, prices, tables, orders, order_lines, kitchen_tickets, order_events, checks, discounts, shifts.
Stock/food
items, uom, unit_conversions, stock_locations, batches, inventory_movements, stock_counts, transfer_requests/lines, recipes/version/ingredients, waste.
Procurement
suppliers, requests/lines, approvals, RFQs, quotes, purchase_orders/lines, goods_receipts/lines, supplier_invoices, matches.
Money
payments, payment_attempts, allocations, refunds, invoice/lines, credit_notes, journals/entries, accounts, accounting_periods, reconciliations.
CRM/operations
customer_preferences, consents, loyalty_events, promotions, events/venues, employees, rosters, attendance, assets, maintenance_tickets, feedback.
Integration
provider_connections, webhook_events, outbox_events, notification_jobs, export_jobs, import_jobs, integration_errors.
 
7.1 Storage and lifecycle
Store media/exports/attachments in private Laravel storage outside public webroot (optional object storage), with tenant namespace and scoped authenticated/expiring downloads; public published CMS assets intentionally segregated. Use soft archival for non-financial reference records where needed; preserve immutable postings and audit. Avoid personal information in logs, analytics or error tracking. Document retention category, deletion/hold, restore granularity, export format, data controller/processor responsibilities and lawful purpose in customer agreements. Deleting a tenant is a dedicated controlled process; tenant backup restoration must not expose other tenant data.
8. Recommended architecture and integration contracts
8.1 Technology baseline (proposed)
Layer
Proposed design and rationale
Frontend
Laravel Blade templates, Livewire, Alpine.js, Tailwind CSS, prebuilt static assets, responsive installable PWA. Lightweight POS client interactions with server authority; cache only safe public or scoped data.
Backend
Laravel 13 / PHP 8.3+ modular monolith, Eloquent, versioned REST/OpenAPI, Form Requests, middleware, policies, services and transactions. Separate tenant and platform guards.
Database
MySQL/MariaDB InnoDB, utf8mb4, migrations, composite tenant keys and indexes. Fail-closed tenant context and scoped repositories/policies; no assumed RLS. Real-engine concurrency/negative scope testing. SQLite optional for development only.
Cache/jobs/realtime
Database-backed cache, queue and sessions; per-minute Laravel scheduler with bounded jobs and overlap locks. Adaptive short polling/cloud KDS, authorized local realtime on edge; optional VPS websocket/Redis, not baseline.
Storage
Private Laravel filesystem outside document root with authorized downloads, safe upload/scan, storage quota and backup; optional S3-compatible adapter, not mandatory.
Identity
Secure identity provider or vetted auth library; MFA for privileged roles, short-lived session/token policy, revocation; safeguards against credential stuffing.
Hosting
cPanel-compatible shared PHP hosting or VPS; approved subdomains/TLS, public directory document root, one cron, prebuilt assets, no required Node.js runtime, Docker or long-lived services. Region/capacity/backup/residency verified; staging separate.
Observability
Structured redacted logs, metrics/traces, alerting, dashboards and error correlation; separate tenant usage from security audit.
Engineering
Monorepo with shared types/validation and UI primitives; CI/CD, unit/integration/e2e tests, migration dry-run and rollback planning, secret manager, code review.
 
Begin with a modular monolith rather than microservices: it reduces operational overhead and simplifies atomic booking, inventory and financial changes. Allow later extraction through module contracts and outbox events. A single frontend is not a single permission boundary: control-plane endpoints and credentials must be separated. Start with a logically scoped shared MySQL/MariaDB database on a cPanel-compatible plan; dedicated databases or VPS hosting are enterprise options after tested routing, migrations, monitoring and restore. Shared hosting is an entry deployment, not a performance guarantee for busy multi-property hotels; promote based on measured resource usage.
8.2 Logical architecture
Staff web/PWA, guest web and platform console → verified hostname/TLS gateway and authentication → tenant-resolution and entitlement policies → module services → transactional MySQL/MariaDB. A single scheduled Artisan entry runs bounded database queue jobs and durable outbox processing; scoped incremental polling handles cloud event updates; private Laravel storage handles authorized files. Provider adapters connect external payment, notification, accounting, channel and fiscal services. Platform telemetry receives redacted data; tenant reports query scoped read models. Hybrid sites have a managed LAN edge HTTPS service and durable local store/outbox; enrolled POS/KDS/tablets and local print agent connect to edge, not public printer ports. Edge initiates authenticated outbound cloud synchronization. Online clients read synced views and route writes to the authoritative edge per stream. Every layer propagates correlation ID and trusted scope.
8.3 API requirements
Contract
Requirement
Routes
Versioned /api/v1/platform/* for control plane; /api/v1/* for tenant operations with verified tenant context. Public booking endpoints expose minimum data and rate limits.
Examples
POST /reservations/hold; POST /reservations/{id}/check-in; POST /orders/{id}/send; POST /checks/{id}/finalize; POST /payments/attempts; POST /stock/movements; POST /purchase-orders/{id}/receive; POST /config/versions/{id}/publish.
Identity/scope
Server resolves active tenant from verified membership or approved public resource; enforce role, property, outlet, feature, quota and object-level access on each API and Livewire action. Locale derived only from validated tenant/user preference.
Responses
Structured error code, safe message, correlation ID, field errors and retry guidance. 401 invalid authentication; 403 denied; 409 state/conflict; 422 validation; 429 throttled.
Reliability
Use Idempotency-Key for money, reservations and replay; store request hash and result; reject same key with different payload. Use version/ETag on edits to prevent stale writes.
Reporting
Server filtering, pagination, stable ordering, date ranges, well-scoped export jobs. Never trust arbitrary column SQL or filters from configuration.
Events
Verified internal events carry event UUID, type, tenant/property, source ID, schema version, occurred-at; workers deduplicate. External webhooks require signature verification, replay protection and safe retry/dead letter.
Documentation
OpenAPI schemas, examples, access requirements, status codes, paging and integration sandbox contract. Breaking changes require version/deprecation plan.
 
8.4 Integration and device strategy
Integration
Scope and fallback
Payments
Required Chapa merchant integration for Betanor subscriptions: initialize checkout, authenticate callback/webhook, verify server-side, reconcile and activate plan once. Cloud only. Tenant POS/PMS payments remain independent: cash/manual and optional approved tenant merchant adapters. No raw card handling.
Printers/KDS and order devices
Managed print/edge bridge with network or USB adapters, approved device enrollment, outlet/station mapping, print queue, reprint and failure handling. Test actual thermal/ESC-POS models, cash drawers, touchscreen/handheld/kiosk and OS; browser fallback. KDS independent of printer.
Hotel channels
Optional channel manager/OTA APIs, availability/rate/inventory sync, reservation updates, mapping and deduplication, reconciliation. Requires partner access and tested sandbox; do not scrape.
Fiscal/accounting
Adapter for locally required invoicing/fiscal devices and export/accounting software; validate legal and tax requirements with licensed local specialists before go-live.
Notifications
Email/SMS and optional messaging adapters; consent, verified sender, delivery status and retries. Customer can enable provider with secure credential reference.
Identity/biometric
Optional SSO/attendance integrations; minimize personally identifiable data, use vendor agreements and role-based access.
 
8.5 Chapa integration contract and external references
Use Betanor’s cloud backend as the merchant integration boundary. Store secret keys in protected server environment or managed secret store, configure test/live independently and never ship secret to the browser, tenant database or edge. Use an immutable invoice price snapshot and unique tx_ref. Create hosted checkout using POST https://api.chapa.co/v1/transaction/initialize. Verify using GET https://api.chapa.co/v1/transaction/verify/<tx_ref>. The central public callback/webhook endpoint must authenticate the configured webhook scheme and verify the transaction directly with Chapa. Acknowledge only after safe persistence; handle retries and reconcile open attempts. Do not assume a browser redirect or webhook payload alone proves payment. Map provider fields/statuses from the tested contract; verify amounts/references and audit the activation. Confirm betanor.et callback URLs, merchant payout/settlement, refund support, fees and any recurring authorization directly with Chapa before live launch.
Official Chapa documentation (reviewed 29 December 2026): Accept Payment; Verify Payments; Webhooks.
8.6 Subdomain and LAN deployment architecture
Suggested central URLs are hospitality-admin.betanor.et and hospitality.betanor.et; customer hosts use a unique slug.betanor.et. Obtain DNS owner approval, preserve existing records, reserve operational names, configure wildcard or per-tenant DNS and TLS, validate hostname-to-tenant mapping and use scoped cookies. A tenant hostname is not authorization. Cloud-only sites use public HTTPS. Hybrid sites use a distinct trusted local HTTPS endpoint resolved within LAN, with an outbound connection to the cloud. Betanor administers enrollment, deployment, updates and support; customer IT provides power, LAN, approved devices and secure physical access. Do not expose insecure printer or edge services to WAN. Test DHCP/reservation/static printer address, local DNS, certificate lifecycle, VLAN/firewall rules, Wi-Fi resilience and UPS considerations with site IT. Document a supported hardware matrix and minimum sizing after pilot testing.
Component
Authority and failure behavior
Cloud control plane
Authoritative subscriptions, Chapa billing, user/role policy, configuration, domain registry and centralized reporting.
Managed edge
Authoritative local outlet order/cash/KDS stream where assigned; stores durable events, last valid config/lease and print jobs. Cloud-only edge/device fallback may queue provisional cash tickets only.
LAN clients
Connect to local trusted HTTPS endpoint; staff identity and device enrollment checked. No unrestricted direct access to DB or print port.
Print bridge
Approved enrolled service talks to assigned printer; print idempotency by ticket job ID where hardware supports; reprint marked. Printer outage does not lose sale.
WAN or Chapa outage
Local eligible operations continue with signed lease and visible sync errors; external payment/online booking and admin changes wait for verified connectivity.
Edge failure
Recover local DB/queue, use UPS/backups and signed rollback; transfer writer authority only through reconciled controlled procedure. No automatic split-brain.
 
8.7 ESPHO-inspired cPanel hosting and deployment
Reference basis: user-supplied ESPHO-SRS.docx, version 1.0, 29 December 2026, sections 2.1, 2.4–2.5, 3.14, 5.6–5.7 and Appendix C. Adapt its shared-hosting deployment constraints and bilingual CMS pattern to hospitality requirements; do not copy society-specific modules. Laravel 13 requires supported PHP 8.3 or later and its required extensions. Use Composer in build/deploy environment and compiled assets; no production Node server. Verify php CLI matches selected web PHP and has PDO MySQL, required extensions including mbstring, cURL and OpenSSL, sufficient storage/process/DB limits, outbound HTTPS, SMTP, DNS/TLS and per-minute cron before choosing cPanel plan.
Official Laravel documentation, reviewed 29 December 2026: Deployment and server requirements; Task scheduling.
Deployment step
Required approach
1. Hosting preflight
Check hosting provider PHP version/extensions, Composer/SSH or artifact upload, database version, cron frequency/runtime, filesystem permissions, TLS, allowed domains, outbound HTTPS and backups. Confirm CPU, memory, PHP workers, DB connection/disk/inode limits.
2. Secure release
Build assets outside host; package Laravel release and dependencies for target PHP, run secrets through protected server environment, valid app key, APP_ENV=production, APP_DEBUG=false. Private application and storage outside public root; domain root targets Laravel public only.
3. Database
Create limited MySQL/MariaDB user/database with utf8mb4, run reviewed migrations and authorized initial data. Separate staging/prod. Test tenant-aware composite keys, transactions, room-night locks and backups.
4. Domain and TLS
Assign approved DNS/wildcard or per-host cPanel domain; document root points to shared public entrypoint; certificates cover intended hosts; reserve existing betanor.et names. Guard Host and membership.
5. Scheduler
One per-minute cron using confirmed hosting PHP binary and project path, e.g. * * * * * /path/to/php /home/account/hospitality/artisan schedule:run. Configure bounded work, distributed/DB locks and sanitized retained cron diagnostics; no mandatory forever-worker. Run scheduler heartbeat.
6. Verify and release
Cache config/routes/views where appropriate, run staging smoke tests, payment sandbox, locale/tenant tests, host health, rollback and restore. Enable production only after authorization; monitor cron failure, backlog, resources and latency.
 
8.8 Proposed scheduled jobs on shared hosting
Job
Proposed cadence and guard
Heartbeat and queue drain
Every minute; short-lived bounded batch within host CPU/runtime, overlap protection, retry/backoff and failed-job tracking. No payment or posting duplication.
Chapa reconciliation
Every 5 minutes; verify pending attempts within TTL/backoff, escalate mismatches; webhook persists safely before acknowledgement.
Entitlement/renewals
Daily local business schedule for reminders/grace/expiry; verified renewals handled on event; avoid mid-sale interruption.
Scheduled content and translations
Every 5 minutes; publish effective approved versions, invalidate scoped cache and queue notification; no tenant data leakage.
Edge sync and exports
Process authorized bounded batches on request or queue; archive large exports; monitor lag. Device edge handles local real-time independently.
Backups and housekeeping
Daily or contracted schedule; encrypted off-host retention, restore drills, rotate old job logs/expired tokens, safe cache maintenance within hosting limits.
 
Do not assume shared hosting supports point-in-time recovery, wildcard certificate automation, persistent WebSockets or a stated throughput. Benchmark actual hosting and migrate to VPS or managed database when limits, queue backlog, latency, required RPO/RTO or tenant SLA demand it. Edge software remains a separate approved local server; its persistent LAN services are not installed on cPanel.
8.9 Localization data and runtime design
Use Laravel locale middleware and stable application keys in a reviewed base English/Amharic catalog. Store tenant override versions in DB (tenant_id, locale, key, draft/published value, version, author, timestamps); use localized content records or validated bilingual fields for tenant-owned entities. Resolve effective locale from user override/guest selection, tenant default, platform default; resolve exact tenant published string then matching base, then documented English fallback. Cache by tenant + locale + published version and invalidate safely. Avoid editing lang files, caching another tenant’s text, translating stable status codes or embedding executable template expressions. Local edge stores last verified published language/config package. Do not promise automatic translation quality; tenant admin enters or reviews English/Amharic text. Validate text in real screens and actual printers; use appropriate Ethiopic-capable font in PDF and verified raster fallback where supported.
9. Security, resilience and non-functional requirements
Targets below are proposed minimum acceptance targets, subject to performance baseline, hosting selection, pilot network conditions and customer contracts. Define a load-test environment and dataset in advance.
ID
Requirement and measurable target
NFR-01
Tenant isolation: zero cross-tenant data disclosures in negative API, export, storage, realtime, cache, queue and report tests. Enforce Laravel tenant context, policies/repositories, composite tenant keys and least-privilege DB role on MySQL/MariaDB; test explicit raw queries and background scopes; no permissive fallback or assumed RLS.
NFR-02
Protect transport with TLS; use encrypted managed storage/backups and secret manager. Strong password hashing where locally managed; MFA for platform and tenant privileged admins. Never log passwords, tokens or payment secrets.
NFR-03
Apply least privilege, deny by default, object access and feature/quota checks server-side. Role changes and account disable revoke affected sessions; session timeout configurable within security bounds.
NFR-04
Prevent common web/API risks through validation, escaping/sanitization, CSRF defense where cookies used, secure cookies, rate limits, safe upload/download, redacted errors, dependency scanning and review.
NFR-05
Audit login failures, permissions, support access, exports, finance/stock transactions, config publish/rollback, billing and destructive actions. Append-only or tamper-evident retention, restricted access and redaction; no routine hard delete.
NFR-06
Performance target: p95 common authenticated read ≤500 ms and normal transactional write ≤800 ms server-side under agreed pilot load, excluding external provider latency. Target perceived POS interaction ≤200 ms for local interface actions.
NFR-07
First usable POS/front-desk view ≤2.5 s p75 on agreed mid-range device and test network; lightweight images, lazy loading, route splitting, bounded pagination and safe caching. Profile degraded bandwidth; display progress and avoid duplicate taps.
NFR-08
Scale benchmark profile: 50 tenants, 100 properties/outlets, 250 concurrent staff and 10,000 orders/day across platform; shared host must first pass actual pilot load, then migrate/upgrade if insufficient. No guarantee this profile fits shared hosting. No unbounded reporting queries on transaction path.
NFR-09
Proposed availability: 99.9% monthly service availability excluding defined approved maintenance; instrument endpoint health, database, queues and provider failures; establish incident notification and recovery runbooks.
NFR-10
Proposed enterprise recovery target: RPO ≤15 min and RTO ≤4 h where monitored backups/PITR are available. For shared hosting verify actual backup interval/restore capability, document different contract or upgrade. Perform scheduled restore drills and tenant-scoped export/recovery validation. Do not claim achievement until demonstrated.
NFR-11
PWA: installable, responsive from small phones to desktop/touch POS; update service worker safely; no cache leakage across logout or tenant switch. Offline and managed LAN/edge limitations as section 6.
NFR-12
Accessibility target WCAG 2.2 AA for core flows; test keyboard, labels, focus, contrast, non-color statuses, error feedback and responsive reflow. English and Amharic mandatory with tenant-controlled stored translations, language preferences, appropriate fonts, and configurable timezone/currency.
NFR-13
Financial integrity: all postings balance, amounts deterministic; no duplicate events on retries, storage failure or callback replay. Concurrency tests for room holds, finalization, stock and sequence generation.
NFR-14
Maintainability: typed interfaces, documented modules, schema migrations, CI checks, tests for core rules and controlled rollback. A deploy must not reset tenant settings or entitlements.
NFR-15
Privacy: data minimization, role-restricted sensitive fields, consent/preferences, scoped export/correction processes, retention and secure deletion; validate applicable rules in each jurisdiction before sale.
NFR-16
Operational support: uptime/error/latency, queue lag, failed payments, printer integration status and backup health alerts; diagnostic event IDs and documented incident triage; support access explicitly scoped and monitored.
NFR-17
Hybrid LAN proposed pilot target: p95 local POS order commit ≤300 ms and KDS update ≤1 second on agreed wired/Wi-Fi LAN with healthy edge. Run WAN-disconnect and multi-terminal tests; record observed throughput/latency.
NFR-18
Local edge resilience: durable commit before acknowledgement, survive process restart/power-loss simulation; proposed 24-hour WAN interruption test with valid lease and 10 concurrent LAN devices. No data loss, duplicate postings or unreported conflicts. Exact sizing and offline window subject to pilot.
NFR-19
Payment security: no secret in browser/edge/logs; verify signed/authenticated webhook and server verification; reject mismatched status/amount/reference/currency; test replay and failed callbacks before production.
NFR-20
Domain security: authorized DNS/TLS provisioning and renewals; host allowlist, trusted proxy config, scoped cookies and CORS; unrecognized/foreign host rejected.
NFR-21
Edge/device security: certificate/device enrollment, encrypted transport and storage policy, signed updates, scoped ports, offline lease expiry and revocation on reconnect; no direct public printer bridge exposure.
NFR-22
Portability: deploy to compatible cPanel PHP/MySQL with single minute cron, database cache/queue/session, precompiled assets and no required permanent processes. Run scheduler, payment/queue and migration smoke tests on host.
NFR-23
Localization: all core flows bilingual; zero raw keys/malformed Amharic glyphs in approved screens and PDF; tenant isolation, user preference, fallback, import/export, publishing and edge cache verified. Translation coverage audited before release.
NFR-24
Hosting resource control: measure actual CPU/runtime/memory/DB sessions, disk, job lag and polling load; chunk jobs within provider caps, no overlaps or long requests. Define migration thresholds and observed SLA before customer commitments.
 
10. Verification, acceptance and release readiness
10.1 Minimum acceptance matrix
Test ID
Scenario and required evidence
Mapped scope
AT-01
Create tenants A/B; attempt direct and indirect cross-tenant retrieval and mutation via IDs, files, event subscriptions, cache and exports. All fail safely; logs prove denial.
PLT, ADM, NFR-01
AT-02
Create plan, activate one tenant, disable module and exceed quota; UI hides and backend denies; upgrade restores access without deploy.
PLT, ADM
AT-03
Book last room concurrently from two users/public site; one succeeds, another receives conflict. Cancel/expire releases inventory.
PMS
AT-04
Check in, post room charges/POS room transfer, run audit twice, settle, check out and clean. No duplicates; folio reconciles.
PMS, POS, OPS, FIN
AT-05
Dine-in → kitchen/bar routing → split bill → split tender → receipt → refund with approval → shift closure; expected stock and revenue match.
POS, KDS, FIN, INV
AT-06
Replay provider payments and callbacks and finalize twice; one accounting effect; invalid signature rejected; pending is not paid.
POS, FIN, NFR-13
AT-07
Receive partial PO, match invoice, transfer stock, count and approve variance; ledger balances and audit present.
INV, PRC, FIN
AT-08
No-code draft/publish/rollback tax policy, template, new optional field, module flag and approval threshold; history and server validation intact.
ADM, WEB, PLT
AT-09
Cloud-only approved device queues provisional cash ticket; hybrid LAN continues shared POS/KDS with WAN disconnected. Restart and replay; one cloud posting per UUID, explicit reconciliation.
POS, EDGE, NFR-11/18
AT-10
Test report filters, dashboard calculation fixtures and export job at large size; no cross-scope rows, metrics correct.
RPT, FIN
AT-11
Restore backup to isolated environment; verify agreed RPO/RTO, database consistency and tenant scoped export; test incident runbook.
NFR-09/10
AT-12
Run p95/p75, burst, browser/responsive and accessibility tests on representative devices/network; report measured results and deviations.
NFR-06/08/12
AT-13
Disable member and switch tenant on handheld; cached data clears and prior session/realtime channels denied; verify approval separation.
ADM, NFR-01/03/11
AT-14
Complete actual thermal printer receipt/KDS test, payment sandbox/reconciliation, legal fiscal review where applicable.
POS, KDS, FIN
AT-15
Pilot cashier/front desk complete task scenarios unassisted; collect timing, error rate, satisfaction and improvement backlog.
Section 4
AT-16
Choose capacity package, pay via Chapa sandbox; verified success activates exact package once. Test forged, duplicate, wrong amount/ref, failed and abandoned checkout; verify missed webhook recovery and renewal.
BIL, PLT, NFR-19
AT-17
Create new plan/device quota, trial, add-on and price version without deploy; reach limit, upgrade through verified payment; meter retry once, preserve historic data.
PLT, BIL
AT-18
Provision two tenant subdomains; verify TLS and routing; test unknown host, collision/reserved slug, cross-host membership and cookie scope.
DOM, NFR-20
AT-19
Enroll edge, two POS terminals, waiter tablet, KDS, LAN printer, USB printer via bridge; disconnect WAN, order, serve, cash payment and print, restart and reconnect; reconcile one cloud sale.
EDGE, POS, KDS, FIN
AT-20
Tamper/expire edge lease and revoke device; offline entitlement cannot elevate capacity; grace safeguards existing orders and requires verified renewal; no split-brain writer transfer.
EDGE, NFR-21
AT-21
Test printer station routing, cash drawer/scanner if supported, disconnect/retry and marked reprint; no duplicate money/store effects; certify model support only by actual test.
EDGE, KDS, POS
AT-22
Simulate WAN outage, attempted Chapa payment confirmation and central hotel reservation; show online-required/provisional state, prevent false paid status and double booking; replay safe events.
BIL, EDGE, PMS
AT-23
Tenant A saves/publishes Amharic label and menu with English default; tenant B stays unchanged; switch personal language, test fallback/reset, audit, CSV import and rollback.
LOC, ADM
AT-24
Verify Amharic on mobile, POS, KDS, guest booking, PDF and selected physical printer or documented raster/PDF fallback; values/codes unchanged; offline edge updates approved catalog.
LOC, EDGE, NFR-23
AT-25
Deploy staging to compatible cPanel or provider-equivalent test; verify PHP/DB/extensions, private root, one cron, DB queue/cache/session, Chapa reconciliation, bounded scheduler and no long-running dependency.
HST, NFR-22/24
AT-26
Test MySQL/MariaDB tenant isolation on Eloquent, raw queries, route binding, Livewire actions, exports/jobs, cache and files; real-engine simultaneous last-room and payment retries.
HST, NFR-01
 
10.2 Test strategy and definition of done
Unit: deterministic taxes/discounts/rounding, currency, state transitions, entitlement checks, pricing/rates, movement/recipe conversion and metrics.
Integration: real MySQL/MariaDB with migrations, scoped Eloquent and raw query tests, composite tenant keys, transactions/concurrency, queue deduplication, webhook signatures, translation versioning, storage and audit.
End-to-end: seeded fictional tenants, roles, mobile and POS viewport, hotel/restaurant/procurement/finance flows, local offline replays and no-code admin publishing.
Security: automated dependency/static scans and focused penetration review before production; cover privilege escalation, IDOR, upload, injection, session fixation, webhook spoofing and tenant isolation.
Operational: load, restore, alerting, failure injection, printer and provider sandbox, export and rollback rehearsal. Validate actual latency/availability against targets.
Release gate: accepted priority requirements; no unresolved critical/high security or tenant-isolation defects; zero unexplained financial discrepancies; reviewed migrations; approved test evidence, user guides, backup drill, support runbook and tenant onboarding checklist.
11. Delivery roadmap and commercial readiness
Phase
Deliverables / exit gate
0 – Discovery and design
Interview restaurant and hotel staff; map check-in, kitchen, purchase, refund, night audit and receipt workflows; collect sample forms/receipts and device constraints; validate local tax/privacy/payment requirements; agree architecture, role matrix, UX prototypes and acceptance targets.
1 – SaaS foundation
Laravel/cPanel scaffold, MySQL tenant isolation, roles, capacity plans, no-code configuration, English/Amharic catalogs and tenant translation admin, subdomains, Chapa sandbox, edge leases, scheduler, audit and backups. Exit: AT-01/02/08/13/16–18/23/25/26.
2 – Restaurant pilot
Outlet setup, table POS, KDS, cash/manual payments, receipts, shift, inventory, recipes and reports; managed hybrid edge, LAN terminals/ordering machines, print adapters and durable sync. Exit: AT-05/06/07 subset, AT-19–22, actual hardware test and cashier UAT.
3 – Hotel pilot
Rooms, rates, availability, holds, reservations, check-in/out, folios, night audit, housekeeping, POS room charges, guest billing. Exit: AT-03/04 and front-desk UAT.
4 – Operational expansion
Advanced inventory/procurement, finance reconciliation, CRM/loyalty, events, staff, maintenance, public booking/CMS, notifications and scoped export. Exit: remaining operational ATs and accountant review.
5 – Enterprise and scale
Multi-property consolidation, advanced reporting, integrations via provider contracts, optional dedicated isolation, enhanced SLA, commercial packaging and monitoring. Exit: load, restore, security and integration acceptance.
 
Do not request a single AI-generated production release. Use one repo, small reviewable vertical slices and acceptance tests. Start with the restaurant POS due to rapid workflow validation; if a hotel pilot is secured first, move phase 3 before phase 2 except for shared money/inventory kernel. Estimate cost and duration only after confirming team capacity, integrations, pilot scope, data migration and hardware. Deliverable-based gates are stronger than arbitrary calendar estimates.
11.1 Deployment and operating model
Environments: local development, CI tests, staging with synthetic data, and separately credentialed production. Infrastructure configuration is versioned; production credentials live in a secret manager, not repository or CMS.
Release: migrations reviewed against realistic data, snapshots/backup verified, deploy with feature flags and canary tenant, health checked, rollback or forward-fix documented. Avoid destructive migration on initial release; expand/contract schema changes.
Onboard each tenant using business registration/profile, service agreement, plan, property/outlet settings, room/menu/stock import, staff role mapping, test receipts, trial UAT, data migration sign-off and training.
Operate via incident severity, support channels, response targets by contract, change requests, maintenance notices, status updates, customer billing and renewal. Provide in-app documentation and role-based quick guides.
Commercial sellable assets: live demo tenant containing synthetic data, website/product brochure, package matrix/price list, proposal and agreement, customer setup checklist, data processing/retention terms, help center and recorded training.
Monitor adoption: active tenants, renewal/churn, POS transactions, booking completion, onboarding time, support ticket rate, sync errors and service latency. Use consented aggregate non-identifying telemetry.
12. Decisions required before build and go-live
Decision
Proposed default / confirmation needed
Product identity
Betanor Hospitality is a working name; confirm branding and trademark availability before public launch.
First pilot
Restaurant-first SaaS core; confirm anchor customer and devices; hotel workflow next or reordered as needed.
Pricing and plan limits
Capacity-level package and add-on editor; confirm ETB price, property/outlet/room/staff/device/edge/storage/volume limits, grace and service level. Recommended subscription renewals by Chapa payment link.
Tax and fiscal invoicing
Configurable tax/service charge/rounding; validate applicable Ethiopian or customer jurisdiction rules and fiscal/printer requirements with qualified specialist before rollout.
Payment providers
Chapa is required for Betanor subscription billing. Confirm merchant account, secure keys, webhook credentials, settlement/refund processes, fees and whether automatic recurring authorization is supported; initially invoice/payment-link renewals. Tenant guest payments remain separate.
Hosting and residency
ESPHO-style cPanel-compatible Laravel/PHP/MySQL with optional VPS and separate LAN edge; verify PHP/DB/cron limits, TLS/subdomains, backups, provider capacity, site infrastructure, residency and cost before live.
Offline behavior
Managed hybrid LAN edge with sole local stream authority; cloud-only provisional cash fallback. Confirm edge appliance/OS, approved device/printer models, offline grace and lease duration, sizing, local hotel room authority and support responsibilities.
Accounting scope
Operational balanced subledger and exports at launch; full statutory accounting/payroll only after qualified review and agreed scope.
Language and localization
English and Amharic required; tenant admin saves/versions translations, tenant default and user override, bilingual content/receipts, edge sync. Review glossary, Ethiopic print support and actual date/business conventions.
No-code scope
Typed config, modules, templates, rules, workflows, safe layout/fields, version and rollback. Novel executable logic, new DB schema and external adapters require reviewed development.
Legal and privacy
Confirm user/guest data collection, notices, retention, DPA, export/delete rights, role access and security obligations with applicable specialists.
 
Approval: product owner, operations pilot leads, technical lead/security reviewer, and finance/compliance reviewer should approve the requirements baseline and changes via a traceable backlog. Requirements and phase gates are a proposed product design, not a certification, binding SLA or completed implementation.
