# Review kits: real suppliers, real margins, and a first test order

Researched **December 20, 2026**. Nothing was bought, no carts or accounts
were created, and prices below are what supplier pages showed on that date
(or on the dated check noted). Where a price hid behind a configurator or
checkout, this file says so instead of guessing.

## The short version

- **The products make money at our prices, as long as Kalyani assembles them
  herself.** Materials run roughly $3 for a card, $1.50 for a sticker,
  $2.30–$3.50 for a counter stand, and $5.60–$9 for a wall plate. Against
  $14.95 / $14.95 / $39.95 / $29.95, that's healthy.
- **Shipping is the real cost, not hardware.** Since July 2026 USPS charges
  one Ground Advantage price for anything under 1 lb — $7.33–$8.95 from
  Charlotte with an online label. Tracked shipping on a $14.95 card eats
  most of the margin; the same card as a nonmachinable letter costs about
  $1.31, untracked. Customers should pay shipping, or kits should push
  toward bundles.
- **Drop-shipping doesn't fit our prices.** Tap Tag's white-label program is
  the one credible US service that prints, encodes, and blind-ships, but its
  partner pricing (30% off retail, plus $8 shipping per order, plus a $200
  refundable deposit) loses money on cards and stickers at $14.95. It's a
  fallback if volume outgrows Kalyani's time and prices go up first.
- **Cheap ready-made stands are unusable.** Almost every pre-printed Google
  review stand carries Google's logo, five gold stars, or both — Review
  Zaps ($10 at 50) explicitly refuses to change the layout. Our rules (no
  Google logo, no rating ask, ask everyone) mean custom artwork isn't
  optional. It's the compliance point, and luckily it's also cheaper.

The recommended model: **generic StampGrowth stock at home, personalized per
order.** Kalyani programs each tag with her phone from the admin programming
sheet, prints that shop's QR (label or stand insert), tests both, packs, and
ships. I can't do any of that physical part — the software gives her the
exact URL and QR per piece, and the rest is hands.

## 1. Cards and stickers

### Custom-printed NFC cards (10–100)

| Supplier | Product | Price | Notes |
|---|---|---|---|
| **Tagstand** (California) | Small-batch white PVC CR80, NTAG215/213 | Listed $2.60; quantity ladder lives in their online designer, not verified | No minimum, printed and encoded in the USA, typical production 1 week. Best first call |
| **GoToTags** (WA) | Printed PVC badge, NTAG213 | $8.20 at 10, $3.10 at 25, $2.65 at 50, $2.25 at 100 | Full-bleed CMYK; second side showed +$3.34/unit, worth confirming by quote. Variable QR +$0.04 |
| **Seritag** (UK) | Custom PVC NTAG213 | £1.95 at 100–199, £1.20 at 200 | Best spec for the money — both sides, per-card unique QR, variable encoding for pennies. But ~4 weeks + UK shipping + 10% US tariff surcharge |
| **CustomGoods** (US) | NTAG213 badge cards | $2.34 at 25, $1.64 at 50–100 | Cheapest on paper, zero reviews, page contradicts itself on encoding. Unproven |
| **Print Peppermint** | 30pt PVC NTAG213 | $15 at 25, $4.50 at 100 | Nice card, free proof and shipping, but one URL per order unless quoted |

Encoding as a service costs $0.19–$0.23/tag at GoToTags and pennies at
Seritag, but at our volumes phone encoding is cheaper and every card leaves
tested, which no supplier service proves.

### Stickers and tokens

- **Tagstand custom on-metal token** (listed $1.02, 30mm rigid PVC with
  adhesive, UV inkjet) is the right "sticker" product: it looks and lasts
  like a product, and it works on metal counters and registers. Their paper
  inkjet stickers ($0.80–$0.88) won't survive daily wipe-downs.
- Blank NTAG213 stickers are $0.38–$0.44 at GoToTags; on-metal blanks
  $0.53–$0.58 at 100. Amazon blanks are cheaper (~$12.49–$13.99/100 in
  Oct–Dec 2026 roundups, not verified live) but unnamed sellers and
  unguaranteed chips aren't worth saving $0.30 on a product we sell. Fine
  for bench prototypes.
- Standard tags fail on metal and struggle on POS terminals and fridges.
  Make on-metal the default for anything adhesive and say so in the listing.

### Per-shop QR labels

Avery waterproof round labels printed at home win outright: 60 for $11.99
(+$6.95 shipping), or a 300-pack for $37.78 at Best Buy — **13–20¢ per
shop**, printed the same day, several shops per sheet. Sticker Mule
($72/50) and StickerApp ($54/50) price per design, which punishes a unique
QR per shop. Thermal labels darken with heat and light, so they're out for
anything that must scan in a year. Use waterproof film, laser if possible,
and test-scan a printed sheet before committing to a size.

### What doesn't fit

Popl, Mobilo, Linq, Dot, and Vistaprint NFC sell a profile platform with a
card attached ($14.99–$49.99 plus subscriptions, pointing at their profiles,
not our URL). BayScan is library RFID in rolls of 2,000. Etsy's category is
literally "Google 5 Star NFC" — "Tap to Collect 5-Star Reviews," one seller
advertising the review page "defaulted to 5-stars," Google logos everywhere,
$10–$30 a card. Skip all of it.

## 2. Stands and plates

Each shop needs its own QR, so batch printing only works with variable
printing or a redirect someone else controls. That leaves DIY, Tap Tag, or a
custom-artwork Etsy seller at retail prices.

**DIY counter stand, $2.24–$3.52 in materials:** a 5×7 acrylic T-holder
(Amazon 30-pack $36.09 = $1.20 each, 15-pack $25.29 = $1.69; one listing
contradicts itself on pack count, so confirm live before ordering), an
NTAG sticker behind the insert ($0.20–$0.26), a printed insert (~$0.41 for
half a Staples color letter sheet, or home-printed), and an 8×6×4 box
($0.43–$1.00). Displays2Go's slant-back holder (~$4.39) is the
consistent-supply fallback if the Amazon holders look cheap in hand.

**DIY wall plate, $5.84–$9.03:** an Azar 5×7 wall holder ($4.80 in a
10-pack at Staples; adhesive version $7.20–$11.31), sticker, insert, box.
The wall holder is oddly the expensive part — the stand costs less to make
and sells for more. Skip standoffs; they cost more and ask a shop owner to
drill into their wall.

NFC reads through 3–6mm of clear acrylic within 1–3cm (Wetop's published
spec), and these holders sit inside that range, so a sticker behind the
paper insert should read through the front. "Should" is doing work in that
sentence: 25mm coin tags have small antennas, and only a physical test with
a real iPhone and a real Android settles it. Print a clear "tap here" mark
on the insert.

**Custom printed acrylic** is the premium version, not the launch version.
Vistaprint table signs are $24.99 for one, Signs.com is lobby-sign pricing.
The one lead worth five minutes is Sticker Mule's configurator — if a 5×7
sign with the shop's QR printed directly on it lands near $8–$12 with free
shipping, it becomes a premium tier. I couldn't verify that price without
uploading artwork.

**ZappyCards** deserves one email: can the custom stand ship with no Google
logo and no stars, and what do 10/25 cost? Their standard stand is $20 each
at 10, $16 at 20, but the custom tier table and face design weren't
verifiable.

## 3. Per-unit economics

Planning numbers, typical Zone 5 customer, Stripe at roughly 2.9% + 30¢,
before tax and before Kalyani's time. USPS prices are Notice 123, Oct 4,
2026 – Jan 17, 2027; a January increase adds a few dimes per parcel.

| Product | Price | Materials + pack | Postage | Stripe | Left over |
|---|---|---|---|---|---|
| Card, letter (untracked) | $14.95 | ~$3.25 | $1.31 | $0.73 | **~$9.65** |
| Card, tracked parcel | $14.95 | ~$3.25 | $8.24 | $0.73 | **~$2.70** (Zone 8: ~$2.00) |
| Sticker/token, letter | $14.95 | ~$1.70 | $1.31 | $0.73 | **~$11.20** |
| Sticker/token, tracked | $14.95 | ~$1.70 | $8.24 | $0.73 | **~$4.30** |
| Wall plate, parcel | $29.95 | ~$6.50 | $8.24 | $1.17 | **~$14.00** |
| Counter stand, parcel | $39.95 | ~$3.20 | $8.24 | $1.46 | **~$27.00** |
| Counter + Tables Kit | $74.95 | ~$9 | $8.24 if under 1 lb | $2.47 | **~$55** |

Plainly: **a single tracked card or sticker with free shipping barely makes
money, and once you count 6–10 minutes of Kalyani's time it doesn't.**
Everything else is comfortable, and bundles are where the money is, because
a bundle under 1 lb ships for the same price as one stand. The fix isn't
raising prices, it's shipping policy:

1. Customer pays shipping — flat $7.95 covers most zones, $8.95 covers all
   of them — with free shipping over a threshold that pushes bundles.
2. Or cards/stickers go as untracked letters by default with a paid tracked
   upgrade, accepting occasional "never arrived" resends.

The three customization models, compared:

- **(a) Generic stock + phone programming (recommended).** Cheapest by far,
  every unit tested, design can change next week, no deposit, no one else's
  redirect. Costs Kalyani 6–16 minutes per order depending on product.
- **(b) Print-on-demand per order.** Mainstream platforms (Printful,
  Printify, Gelato) don't encode NFC at all. Sticker Mule acrylic might work
  for a premium stand; unverified.
- **(c) Encode-and-drop-ship (Tap Tag).** Real, US-based, next-day blind
  shipping, API and webhooks. But 30% off retail plus $8 shipping means a
  card lands at $18.47–$25.47 against our $14.95. Their own worked example
  is a $30 card. Revisit only after a price rise or if order volume outgrows
  Kalyani's time — roughly 100 orders a week is where self-fulfillment
  becomes a part-time job.

## 4. Configuring and shipping, honestly

I can't program a tag, print an insert, or pack a box. Here's Kalyani's
actual per-order routine, with the admin programming sheet already giving
the exact `?src=kit_nfc` URL and `?src=kit_qr` QR per piece:

1. **Open the order in admin** and get the shop's URL onto her phone
   (1–2 min). A small internal page showing each order's URL as a QR to scan
   would cut the fiddliest step — worth building.
2. **Program with the free NFC Tools app:** Write → Add a record → URL/URI →
   paste → hold the tag to the phone. The write takes 1–2 seconds; the whole
   step is about a minute once practiced. Our URL (~52 characters) fits an
   NTAG213 easily, so there's no need to pay for NTAG215 on capacity.
3. **Test tap and scan the QR, and check it's the right shop** (under a
   minute). This isn't optional. A chip pointing at the wrong shop is worse
   than a dead one.
4. **Lock the tag, after the test.** An unlocked tag in public can be
   rewritten by anyone with a phone in seconds, and a review card pointing
   somewhere malicious is a real liability. The tradeoff: a locked card
   can't be repointed if a slug ever changes, which argues for stable slugs.
   My recommendation is test-then-lock as house policy, but it's Kalyani's
   call and the programming sheet asks until she makes it.
5. **Print and cut the insert or QR label, assemble** (stand: 2–3 min; a
   guillotine cutter matters more than the printer, because a crooked insert
   in clear acrylic reads as homemade).
6. **Pack with a setup card, label through Pirate Ship** (free account,
   commercial USPS prices or below, presets per product, tracking and $100
   insurance included on Ground Advantage), mark shipped in admin with the
   tracking number, which emails the customer.

Totals: roughly **6–10 minutes for a card, 10–16 for a stand**, less when
batched. Letters go in the mailbox; parcels can use free USPS pickup. One
trap worth knowing: a 6×8 rigid mailer can still go as a nonmachinable
letter, but a 7×9 rigid mailer pays parcel prices. Buy 6×8, and confirm
with a clerk at the local Post Office before the first batch.

What I can automate next, in order of value: the phone-friendly programming
page (scan a QR, URL ready to paste, tick each piece tested), Pirate Ship
CSV export from admin, inventory counts with low-stock warnings, and a
print sheet that lays out several orders' inserts and QR labels on letter
pages. Tracking emails already exist.

**Tax and returns, briefly.** Shipping physical goods from North Carolina
means NC sales tax from day one; other states only matter at $100,000 of
sales into one state, which isn't a launch concern. Stripe Tax Basic for NC
only is enough, and a one-hour accountant consult beats guessing. For
defects, the category norm is free replacement without asking for the dead
unit back — return postage costs more than the product — plus a 30-day
money-back window.

## 5. Recommended first test order

Small on purpose. The job of this order is to answer questions no website
can: does the tag read through the holder on real phones, does a $1.69
Amazon holder look like a $39.95 product, and how does Tagstand's print
actually look in hand? It also produces real photos for the order page,
which today shows labelled mockups.

| Item | Why | Budget |
|---|---|---|
| Tagstand custom cards ×10, final StampGrowth artwork | Judge print quality before a 100-run | ~$26 (ladder may be lower) |
| Tagstand custom on-metal tokens ×10 | The sticker product, tested on metal | ~$10.20 |
| Amazon 5×7 T-holders, 15-pack | Stand prototype + first customers | $25.29 |
| Azar 5×7 wall holders, 10-pack (Staples) | Plate prototype + first customers | $47.99 |
| NTAG stickers 50-pack | Behind inserts; bench stock | ~$12.69 |
| Avery waterproof round labels, 60 | Per-shop QRs | $18.94 incl. shipping |
| 6×8 rigid mailers, 50 | Card letters (right size) | $17.45 |
| 8×6×4 boxes, 25 | Stands and plates | $24.99 |
| **Subtotal** | | **~$183.55** |

Plus tax and inbound shipping I couldn't verify without checkout — plan on
**roughly $200–$230 all-in**. Two prices need a live check in Kalyani's
Chrome first (Tagstand's designer ladder, and the Amazon holder pack count),
and her shipping address is hers to enter. I'd rather confirm those two than
hand her a fake-exact total.

**Not yet:** a 100+ card run (Seritag becomes interesting then, with per-card
QRs), the Tap Tag deposit, a thermal label printer, custom acrylic, setup
cards in bulk (500 for ~$25 from Vistaprint makes sense once the lineup
stops moving), and any inventory beyond a few weeks of hoped-for orders.

## Decisions for Kalyani

1. Approve the test order above, and check the two unverified prices with me
   in Chrome before paying?
2. Final artwork for the card and token — the mockups say "How did we do?"
   with outline stars and no rating ask. Good enough to print, or change it?
3. Shipping policy: customer pays flat shipping with a free threshold, or
   untracked letters for cards?
4. Lock tags after testing (my recommendation), or keep them rewritable?
5. Does she have a printer and cutter she trusts for inserts, or is Staples
   the print route?
6. NC sales tax registration and a returns policy, before Stripe checkout
   for kits switches on.

## What I couldn't verify

Tagstand's quantity ladders, setup fees, and shipping; GoToTags/CustomGoods
shipping; Tap Tag's real partner prices (whether 30% comes off sale or
regular retail — their example suggests regular, the worse case);
ZappyCards' custom tiers and face; Sticker Mule's 5×7 configurator price;
live Amazon prices (some crawls were months old); Pirate Ship's exact
under-1-lb quotes without an account; and print quality anywhere. Only a
sample in hand answers that last one.

## Key sources (checked Dec 20, 2026 unless noted)

- Tagstand small batch: https://www.tagstand.com/product-categories/custom-online-order/custom-small-batch-fast-no-minimums/
- Tagstand on-metal token: https://www.tagstand.com/products/custom-small-batch-nfc-guard-tour-token-white-on-metal-token-with-adhesive-ntag213-30mm-round
- GoToTags printed badge: https://store.gototags.com/printed-pvc-nfc-badge-ntag213-nfc-tag/
- Seritag custom card: https://seritag.com/nfc-tags/cp-cards-ntag213
- Tap Tag white label: https://taptag.shop/pages/white-label-program
- Review Zaps (Google logo fixed): https://reviewzaps.com/products/custom-google-review-stands
- Displays2Go 5×7 slant-back: https://www.displays2go.com/M-2451/Acrylic-Sign-Holder-Slant-Back-Design
- Avery 22817: https://www.avery.com/products/labels/22817
- USPS Notice 123 Ground Advantage: https://www.resalemargin.com/usps-ground-advantage-rates
- Wetop NFC-through-acrylic spec: https://wetopacrylic.com/products/acrylic-displays/nfc-review-stands/
