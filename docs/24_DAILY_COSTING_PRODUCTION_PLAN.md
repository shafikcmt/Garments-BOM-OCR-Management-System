# Daily Company Costing & Production — Plan (DRAFT, not built yet)

Status: plan only. Waiting for the owner's answers to the open questions below.
Reference file: `Format_of_Daily_OT_Report.xlsx` (uploaded by the owner; Unit-02, line-wise daily wages, OT, production, profit/loss).

## 1. What the reference file contains

| Sheet | Purpose |
|---|---|
| `1` … `31` (day sheets) | One sheet per day. Row = Section (Line-8..16, Line-154..168, Cutting, Packing, BS, SG, Sample, Gen. Staff). Columns: General Duty (8 hrs), 2-Hr OT (Requisition vs Actual), Extra OT (Requisition vs Actual), Summary, Rate/Pcs, Total Income, Profit/Loss, OT reason, Audit observation (Buyer, Style, Production Qty) |
| `Production Format` | By-line / by-day / by-hour production (Total Working, hourly Production, Total Prod.) |
| `Sheet1` | Daily/weekly summary: Section-wise Day Wages + Day Com-OT amount |
| `Costing H.O` | Period summary: per-pcs wages and OT cost, Target vs Actual, Revenue, Employee Benefit, Avg cost/pcs, Avg revenue/pcs, Profit/Loss |
| `Costing & PL ... ` | Line-wise: Target, Production, Achievement %, Line wages, Other dept wages (allocated), OT+Tiffin, Incentive/Leave/Bonus, Overhead, Line cost, Revenue, Profit/(Loss), all per pcs |
| `Process work H.O` | OT beyond requisition, process-work OT %, excess OT vs approval, factory reply |
| `OPS-1..` | Operation-wise sheets (not yet analysed; ask owner) |

Many cells are broken `#REF!` formulas; the structure is clear, the figures are dummy.

## 2. Proposed module

### Step 1 — Master setup (one time)
- Units (e.g. NCL-2) -> Sections/Lines.
- Section type: Production Line (has revenue) or Support/Service (cost only, allocated to lines).
- Settings: tiffin rate, OT rules, default revenue rate per pcs.

### Step 2 — Daily data entry (easiest possible)
One screen: pick Date + Unit; table with one row per section (auto-loaded).
- Groups: 8-hr duty (Manpower, Wages, Target, Actual); 2-Hr OT (Requisition/Actual Staff, Worker, Hours, Amount); Extra OT (same, OT+Tiffin amount).
- Auto-calculated: total target/actual, difference, avg cost/pcs, income, profit/loss.
- Ease features: Copy yesterday, paste from Excel, Excel template download/upload, Tab/Enter navigation, auto-save draft, Submit day (locks; Admin can unlock).
- Warnings: actual OT above requisition (excess OT), actual below target.
- Optional later: hourly production entry.

### Step 3 — Management report
- Dashboard: today / week / month — wages, OT cost, production, avg cost/pcs, revenue, profit/loss; unit/line ranking.
- Costing H.O report (period): section-wise per-pcs cost, target vs actual, revenue, profit/loss.
- Line-wise P&L: service dept cost allocation + incentive + overhead -> line cost and per-pcs profit/loss.
- OT control report: requisition vs actual, excess/less OT, process-work OT %.
- Excel + PDF export in the reference format.

### Phases
1. Master + daily entry + daily/period summary (Costing H.O).
2. Line-wise P&L (allocation, overhead, revenue) + OT control report.
3. Hourly production, Style/Buyer link, dashboard charts, Excel import of old data.

### Permissions
New permissions, e.g. `manage-daily-costing` (entry) and `view-daily-costing` (management). Admin gets everything via Gate::before.

### Engineering notes (project rules)
- Read `docs/09_FUTURE_ERP_ROADMAP.md` and `docs/12_ERP_IMPLEMENTATION_GUIDE.md` first and place this in a phase.
- Dual DB (MySQL local / PostgreSQL live): use `whereLike`, aggregate in PHP, no raw date/concat functions.
- Additive migrations only; tests; update `docs/17_USER_MANUAL.md` with every visible change; no icon-only buttons.

## 3. Open questions for the owner (Bangla)

**ক. ডাটা এন্ট্রি কে করবে**
1. প্রতিদিনের ডাটা কে এন্ট্রি করবে? HR/পেরোল, প্রোডাকশন অফিস, নাকি অ্যাকাউন্টস? একজন, নাকি ইউনিট অনুযায়ী আলাদা?
2. প্রতিদিন Excel-এর মতো সব সেকশন একসাথে বসাবেন, নাকি এক লাইন করে?

**খ. মজুরি / বেতন**
3. মজুরি প্রতিদিন পেরোল থেকে আসে, নাকি হাতে টাইপ করতে হবে?
4. সেকশন অনুযায়ী দৈনিক মোট মজুরি পাওয়া যায়? নাকি মাসিক বেতনকে ৩০ দিয়ে ভাগ করে দৈনিক হিসাব করব?

**গ. রেভিনিউ**
5. প্রতি পিসের রেট ফিক্সড (যেমন ৪৭.৪৫), নাকি স্টাইল/বায়ার অনুযায়ী আলাদা?
6. রেভিনিউর জন্য Style Library-এর সাথে লিংক করব, নাকি শুধু প্রতি পিসের রেট হাতে দেবেন?

**ঘ. ইউনিট ও সেকশন**
7. কোন কোন ইউনিট আছে (NCL-2 আর কী কী)? প্রতিটিতে কোন লাইন?
8. লাইন তালিকা: Line-8..16, 154..168, 169..183, 311..314 — ঠিক আছে? নতুন লাইন পরে যোগ করা যাবে তো?
9. সাপোর্ট সেকশন (Cutting, Packing, BS, SG, Sample, Gen. Staff, Cleaner) আলাদা এন্ট্রি হবে, নাকি শুধু খরচ?

**ঙ. ওভারটাইম**
10. OT Requisition (আগাম অনুমোদন) সফটওয়্যারে এন্ট্রি হবে? আলাদা অনুমোদন প্রক্রিয়া (জমা -> অনুমোদন) হবে?
11. Compliance OT (২ ঘণ্টা) আর Extra OT-এর রেট নিয়ম আলাদা? Tiffin রেট কত, সেটিংসে রাখব?
12. অনুমোদনের চেয়ে বেশি OT হলে লাল চিহ্ন ও "Excess OT" রিপোর্ট লাগবে?

**চ. খরচ বণ্টন**
13. সাপোর্ট বিভাগের খরচ লাইনে কীভাবে ভাগ হয়? প্রোডাকশনের অনুপাতে, নাকি জনবলের অনুপাতে?
14. Overhead (ভাড়া, অবচয়, জোনাল ও HO খরচ) মাসে একবার এন্ট্রি?
15. Incentive, Leave, Bonus মাসিক, নাকি দৈনিক?

**ছ. প্রোডাকশন**
16. ঘণ্টা-ভিত্তিক প্রোডাকশন প্রথম ধাপেই লাগবে, নাকি পরে?
17. কোন বায়ার ও স্টাইলের প্রোডাকশন হলো, সেটা প্রতিদিন লিখতে হবে?

**জ. রিপোর্ট ও অন্যান্য**
18. ম্যানেজমেন্ট প্রথমে কী দেখতে চায়? দৈনিক সারাংশ, লাইন-wise লাভ-ক্ষতি, নাকি OT নিয়ন্ত্রণ?
19. PDF/Excel রেফারেন্সের হুবহু ফরম্যাটে লাগবে?
20. পুরোনো Excel-এর ডাটা (৩১ দিনের শিট) ইমপোর্ট করতে হবে?
21. OPS-1, OPS-2… শিটগুলো এই মডিউলের অংশ, নাকি আলাদা কাজ?
22. রিপোর্ট কে কে দেখবে? শুধু অ্যাডমিন/ম্যানেজমেন্ট, নাকি অ্যাকাউন্টস ও প্রোডাকশনও?

Unanswered questions: proceed with sensible defaults and tell the owner which default was used.

## 4. Answers log (fill in when the owner replies)

_(none yet)_
