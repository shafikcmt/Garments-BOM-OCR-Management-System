# অ্যাকাউন্টস: Payment Tracker ও B2B Limit — সংক্ষিপ্ত ম্যানুয়াল

পুরনো Excel ট্র্যাকারের কাজ এখন সিস্টেমেই হয়। সব তথ্য PRA ও Workspace থেকে নিজে থেকে আসে, আলাদা করে লিখতে হয় না।

## ১. Payment Tracker

**কোথায়:** বাঁ দিকের মেনু → **Payment Tracker**

- Supply Chain যখনই কোনো PRA **তৈরি (prepare)** করে, তার প্রতিটি PI লাইন এখানে সঙ্গে সঙ্গে চলে আসে। অনুমোদনের জন্য অপেক্ষা করতে হয় না।
- Draft, বাতিল (cancelled) বা ফেরত (rejected) PRA এখানে দেখা যায় না।
- PRA নম্বর, বায়ার, সিজন, সাপ্লায়ার, PO, PI, পরিমাণ, SC/LC নম্বর, পেমেন্ট রেফারেন্স ও স্ট্যাটাস নিজে থেকে ভরা থাকে।
- **ফিল্টার:** সার্চ, Buyer, Season, SC/LC No., Payment (Pending / Done)।
- **Payment Done** হয় তখনই, যখন পেমেন্ট রেফারেন্স লেখা হয়।

## ২. নিজের Excel-এ কপি করা

1. ফিল্টার দিয়ে যে লাইনগুলো দরকার সেগুলো স্ক্রিনে আনুন।
2. **Copy with headings** চাপুন (নতুন শিটের জন্য) অথবা **Copy rows only** (আগের শিটের নিচে যোগ করতে)।
3. Excel-এ গিয়ে ঘরে ক্লিক করে **Ctrl+V** দিন।

শুধু স্ক্রিনে দেখানো লাইন কপি হয়। পুরো ফাইল চাইলে **Download Excel** চাপুন।

## ৩. পেমেন্টের তথ্য লেখা (Accounts ও Admin)

প্রতিটি PRA-র **প্রথম লাইনে** এগুলো লিখুন: **Payment Type** (LC, TT, RTGS, BFTN, Cash, CAD), **LC Open Date**, চারটি LC চার্জ, **Remarks**।

- হাতে লিখতে পারেন, অথবা Excel থেকে কপি করে প্রথম ঘরে ক্লিক করে **Ctrl+V** দিন। একসাথে অনেক ঘর নিচে ও ডানে ভরে যাবে।
- পরিবর্তন করা ঘর **হলুদ** হয়।
- শেষে **Save payment details** চাপুন। না চাপলে পাতা ছাড়ার সময় সিস্টেম জিজ্ঞেস করবে।

## ৪. পেমেন্ট হয়ে গেলে

আগের মতোই **Payments** স্ক্রিনে **Record Payment** চাপুন। তখন Tracker-এ ওই লাইন **Payment Done** হয়ে যায় এবং B2B-তে "LC/TT Done" যোগ হয়।

## ৫. B2B Limit (আগের Dashboard ট্যাব)

**কোথায়:** মেনু → **B2B Limit**

প্রতিটি SC/LC-র জন্য:

| কলাম | মানে |
|---|---|
| Eligible B2B | SC/LC পরিমাণ × BTB % (সাধারণত ৫৫%) |
| Approved for Payment | ওই SC/LC-র সব তৈরি-হওয়া PI-র যোগফল |
| LC/TT Done | যেগুলোর পেমেন্ট হয়ে গেছে |
| LC/TT Pending | Approved − Done |
| Remaining | Eligible − Done |
| Status | Available / Full Utilized / **Exceeded** (লিমিট ছাড়িয়েছে) |

উপরে **All / Running / Closed** দিয়ে ছোট করা যায়। এখানেও **Copy** ও **Download Excel** আছে। নিচে হলুদ বক্সে সেই PI-গুলো দেখায় যাদের SC/LC নম্বর তালিকায় নেই; ওগুলো তালিকায় যোগ করুন।

## ৬. SC/LC তালিকা (প্রথমবার একবার)

**কোথায়:** B2B Limit → **Edit SC/LC list**

**Excel থেকে একসাথে ঢোকানো:** পুরনো Dashboard শিটের C থেকে J কলাম (SC/LC No, LC Date, Last Shipment Date, SC/LC Amount, Importer, Buyer, Season, BTB %) কপি করুন। চাইলে পরে Lien Bank, Season Status, Shipped Qty, Shipped Value-ও দিতে পারেন। **Paste from Excel** বক্সে **Ctrl+V** করে **Import pasted rows** চাপুন। হেডিং সারি নিজেই বাদ যায়; আগে থাকা SC/LC হলে আপডেট হয়।

**একটি একটি করে:** **Add an SC/LC** ফর্ম ব্যবহার করুন; পরিবর্তনের জন্য **Edit**, তালিকা থেকে সরাতে **Delete** (PRA-র কিছু বদলায় না)।

## মনে রাখবেন

- PRA-র Sales Contract আর তালিকার SC/LC নম্বর **হুবহু এক** হতে হবে। বড়-ছোট হাতের অক্ষর ও বাড়তি ফাঁকা জায়গা ধর্তব্য নয়, কিন্তু `/` আর `-` আলাদা।
- Management শুধু দেখতে ও কপি করতে পারে, লিখতে পারে না।
- পুরনো (ইতিহাস) ডেটা এখনো ঢোকানো হয়নি; নতুন PRA থেকেই শুরু।
