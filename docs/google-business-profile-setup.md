# Google Business Profile review monitoring — operator setup

This is everything you have to do in Google's consoles before a single shop
can connect its Business Profile, in the order it actually has to happen.
The code is finished and waiting; Google's approvals are the long part, and
there are two of them. Until both land, `GOOGLE_GBP_ENABLED` stays `false`,
the dashboard says monitoring isn't available yet, and the Places-based
review alerts keep working exactly as they do today.

## First, what this adds over the alerts you already have

Places and Business Profile sound similar and aren't, which is why both
stay in the product.

| | Places API (New) — review alerts | Business Profile — this |
| --- | --- | --- |
| Whose permission | Nobody's. It's public data behind your API key | The shop owner's, through OAuth, per shop |
| What Google shares | The listing's rating and review count | The reviews themselves: stars, words, reviewer, reply state |
| Can the owner reply | No | Yes, from the dashboard |
| Cost shape | Billed per call to the platform | Quota-based, no per-call billing |
| Setup | Enable an API, restrict a key | Apply for access, verify an OAuth scope, then connect each shop |

A shop that never connects Google still gets told when its totals move.
Connecting is what turns "your count went up by two" into the two reviews.

## Step 0 — Check you're eligible to apply

Google doesn't open the Business Profile APIs to anyone with a Cloud
project. Before you spend an afternoon in consoles, confirm all of these,
because a failed check is the fastest route to a rejection email:

- You manage a Google Business Profile that's **verified and active for at
  least 60 days**. It can be your own business or a client's you manage, but
  a brand-new or unverified listing won't do.
- That profile lists a **website** representing the business, and the site
  is live.
- The email you'll apply from is an **owner or manager** on that profile
  (Business Profile → People and access).

If the profile you have in mind isn't verified yet, verification is step
zero and the 60-day clock starts when Google verifies it, not when you
created it. Plan around that rather than discovering it at the form.

## Step 1 — Google Cloud project

Use one project for the whole platform. The OAuth client, the APIs and the
Pub/Sub topic all have to live in it — Google rejects a notification topic
from a different project than the OAuth client, and finding that out later
means redoing work.

1. Go to the [Google Cloud Console](https://console.cloud.google.com/) and
   create a project, or pick the one that already holds your Places key.
   Reusing it is fine and keeps billing in one place.
2. On the project dashboard, copy the **project number** from the Project
   info card. It's the long number, not the project ID string, and the
   application asks for it.
3. Make sure billing is enabled. Pub/Sub needs it even though the volume
   here will cost essentially nothing.

## Step 2 — Enable the APIs

Under **APIs & Services → Library**, enable these. StampGrowth calls the
first four; the rest of the family isn't needed and enabling APIs you don't
call only widens what a leaked credential could reach.

- **My Business Account Management API** — which Google accounts the owner
  manages (`mybusinessaccountmanagement.googleapis.com`)
- **My Business Business Information API** — the listings under those
  accounts, with titles, addresses and Place IDs
  (`mybusinessbusinessinformation.googleapis.com`)
- **Google My Business API** — the older v4 API, which is still where
  reviews and replies live (`mybusiness.googleapis.com`). This isn't a
  leftover; Google hasn't moved reviews to the newer APIs.
- **My Business Notifications API** — pointing an account's notifications at
  your Pub/Sub topic (`mybusinessnotifications.googleapis.com`). Only needed
  if you set up instant notifications in step 6, but enabling it now costs
  nothing.
- **Cloud Pub/Sub API** — likewise, for step 6.

Their quotas will read **0 queries per minute**. That's expected, and it's
also how you'll know approval has landed: an approved project shows 300 QPM.

## Step 3 — Apply for Business Profile API access

1. Open Google's Business Profile API contact form, linked from the
   [prerequisites page](https://developers.google.com/my-business/content/prereqs).
2. Choose **Application for Basic API Access** in the dropdown.
3. Apply from the email that's an owner or manager on the verified profile.
4. Give the project number, the business details, the website, and a plain
   description of the use case: a loyalty platform whose merchants connect
   their own Business Profiles to read their reviews, get alerted to new
   ones, and reply from one dashboard. Say that each merchant authorizes
   their own profile through OAuth and that you don't access profiles you
   weren't granted. That's the thing Google is screening for, so don't make
   them infer it.

Google says requests are reviewed within 14 days. Access is granted to the
project, not to you personally, and it doesn't let you read anyone's data on
its own — each shop still has to connect.

## Step 4 — OAuth consent screen, and the verification warning

This is the second approval, it's separate from API access, and it's the one
people forget until a real customer hits a warning screen.

Under **APIs & Services → OAuth consent screen**:

1. Choose **External**. Internal only works inside a Google Workspace
   organization, and your merchants aren't in yours.
2. Fill in the app name, support email, logo, and the links Google insists
   on: your home page, a **privacy policy**, and terms. The privacy policy
   has to describe this access honestly — that connecting Google lets
   StampGrowth read the shop's reviews and post replies the owner writes,
   that review text is kept no longer than 30 days without a refresh, and
   that disconnecting deletes it. Google's reviewers do read it.
3. Verify the domain in Search Console with the same Google account, or the
   consent screen won't accept your URLs.
4. Add the scopes: `https://www.googleapis.com/auth/business.manage`, plus
   `openid` and `email`. The email is only there so the dashboard can show
   which Google account a shop connected.

**`business.manage` is a sensitive scope, so the app needs Google's OAuth
verification before the public can use it.** While the app is in Testing,
only the test users you list by hand (up to 100) can connect, refresh tokens
expire after seven days, and everyone else is turned away. That's genuinely
useful for your own testing — add yourself, connect your own shop, prove the
sync — but don't announce the feature on it. Publishing without verification
puts an "unverified app" warning in front of merchants and caps you at a
small number of users, which is worse than waiting.

Verification usually asks for a demo video showing the OAuth flow and how
the data is used, plus justification for the scope. Budget days to weeks,
and start it as soon as API access is approved rather than after you've
finished polishing.

## Step 5 — OAuth client and the redirect URI

Under **APIs & Services → Credentials → Create credentials → OAuth client ID**:

1. Application type: **Web application**.
2. Authorized redirect URI, exactly:

   ```
   {APP_URL}/oauth/google/callback
   ```

   For production that's `https://stampgrowth.com/oauth/google/callback`.
   Google compares it character for character — scheme, host, path, and no
   trailing slash — so `http://`, a `www.` you don't use, or a trailing `/`
   all produce `redirect_uri_mismatch`. Add a second URI for local testing if
   you need one; Google allows `http://localhost` for that.
3. Copy the client ID and secret into the server's `.env`, and nowhere else:

   ```
   GOOGLE_GBP_ENABLED=false
   GOOGLE_GBP_CLIENT_ID=...
   GOOGLE_GBP_CLIENT_SECRET=...
   ```

Leave the flag off until step 3 is approved and you've tested with your own
shop. The credentials existing isn't the same as the feature working.

One more `.env` value matters here, and it isn't Google's. OAuth tokens are
stored encrypted under a key derived from `APP_KEY`, and the code refuses a
placeholder or a too-short key instead of producing ciphertext anyone who's
seen `.env.example` could open. If `APP_KEY` is still the example value, set
a long random one now. Changing it later orphans stored tokens and owners
have to reconnect, so it's an operator decision rather than a casual edit.

## Step 6 — Instant notifications through Pub/Sub (optional)

Without this, cron syncs each enabled listing every six hours and owners can
press "Sync now" whenever they like. With it, Google tells us about a new or
edited review within minutes. It's worth doing, and it's also the fiddliest
part, so it's deliberately optional.

**Read this before you switch it on:** a Google account has exactly one
notification setting. Registering ours replaces whatever was there, so if a
merchant also uses another review tool on the same account, one of you stops
getting instant notifications. Scheduled syncs keep working for both. That's
a real trade-off for some shops, which is why this is an operator opt-in
rather than something the code does quietly.

1. In the same project, create a Pub/Sub topic, for example
   `gbp-notifications`.
2. On that topic, grant the **Pub/Sub Publisher** role
   (`roles/pubsub.publisher`) to:

   ```
   mybusiness-api-pubsub@system.gserviceaccount.com
   ```

   Skip this and Google simply can't deliver anything, silently.
3. Create a **push** subscription on the topic pointing at:

   ```
   https://stampgrowth.com/webhooks/google/pubsub?token=YOUR_LONG_RANDOM_TOKEN
   ```

   Invent the token yourself — 32+ random characters — and put the same
   value in `GOOGLE_PUBSUB_TOKEN`. It's the whole gate on that endpoint,
   since Google sends no session and no signature we can check, and the
   webhook refuses everything when the variable is blank. Treat it like a
   password: anyone holding it can make us sync early, though they can't
   inject a review, because a notification is only ever a hint and the sync
   that follows asks Google for the actual data.
4. Set the topic in `.env` as the full resource name:

   ```
   GOOGLE_PUBSUB_TOPIC=projects/{project-id}/topics/gbp-notifications
   GOOGLE_PUBSUB_TOKEN=...
   ```

You don't register the notification setting by hand. When the topic is set,
`GoogleBusinessService::registerNotifications()` calls
`accounts.updateNotificationSetting` for each account a shop connects,
during discovery, asking for `NEW_REVIEW` and `UPDATED_REVIEW` only.
Disconnecting clears it again on a best-effort basis before the token is
revoked. A shop that connected before you set the topic picks it up the next
time someone refreshes its listings.

If you'd rather see what that call looks like, it's:

```
PATCH https://mybusinessnotifications.googleapis.com/v1/accounts/{accountId}/notificationSetting?updateMask=pubsubTopic,notificationTypes

{
  "name": "accounts/{accountId}/notificationSetting",
  "pubsubTopic": "projects/{project-id}/topics/gbp-notifications",
  "notificationTypes": ["NEW_REVIEW", "UPDATED_REVIEW"]
}
```

Two honest caveats about the messages themselves. Google documents the
notification types but has never published a schema for the message body, and
its own prose spells the fields three different ways across versions, so the
parser accepts every spelling we've seen and treats the message as "this
listing changed" rather than as data. And Pub/Sub delivers at least once, so
duplicates are normal; the unique key on the review id means a redelivery
can't alert an owner twice.

## Step 7 — AI reply drafts (optional, independent)

Drafts don't depend on Google approval in any way, but they only have
something to draft from once reviews are syncing. Any OpenAI-compatible
`/chat/completions` endpoint works:

```
AI_BASE_URL=https://api.openai.com/v1
AI_API_KEY=...
AI_MODEL=...
```

Both the key and the model are required; a key on its own would only fail
later and less clearly. Leave them blank and the reply box stays a plain
reply box, with the dashboard saying drafts aren't set up.

What the platform sends is narrow on purpose: the review's text and stars,
the shop's name, and the voice settings the owner wrote. Not the reviewer's
name — not even a first name — and no customer record, email, phone or stamp
history. Drafts are never posted automatically, no draft text is stored, and
a draft that fails doesn't count against the shop's month. GROWTH includes 50
a month and PREMIUM 300; those numbers live in the `ai_reply_drafts` plan
feature, so changing them is a data change rather than a deploy.

Worth deciding before you turn it on: which provider, and what their data
retention terms are. Review text is public on Google, but sending it to a
third party is still something your privacy policy should mention.

## Step 8 — Turn it on, carefully

1. Run migration `014_gbp_monitoring.sql` if the deploy didn't. It's
   idempotent, and the code fails soft without it, but nothing connects
   until the tables exist.
2. Add yourself as a test user on the consent screen, set
   `GOOGLE_GBP_ENABLED=true`, and connect your own shop first.
3. Check the whole path with a real listing: discovery lists what you
   expect, mapping saves, the first sync brings reviews in **without**
   alerting you about the ones that were already there, a reply you post
   appears on Google, and disconnecting removes the synced reviews.
4. Only then publish the consent screen and start verification, if you
   haven't already.

## What the code does with the data, for when someone asks

- **First sync is a baseline.** Existing reviews are stored quietly; only
  reviews that appear afterwards earn an alert.
- **Listings start with syncing off.** An account can manage listings that
  aren't this shop's, so the owner switches on the ones that are theirs.
- **Review words age out at 30 days.** Each sync refreshes the clock for the
  reviews Google returned again. Anything not refreshed in 30 days loses its
  comment, reviewer name and reply text, while stars, dates and whether it
  was answered stay. The purge runs even if you switch the feature off.
- **Alerts carry stars, not words.** Email and push say a 2-star review
  arrived and link to the dashboard, because a customer's comment doesn't
  belong in a mailbox or on a lock screen, and a copy there would outlive
  the 30 days.
- **Disconnecting deletes.** Reviews, listings and tokens go, the token is
  revoked with Google on a best-effort basis, and the alert inbox keeps its
  text-free history so a reconnect doesn't re-announce reviews the owner
  already handled.
- **The sync keeps the newest 500 reviews a listing** (ten pages of fifty).
  For a very large listing that isn't Google's all-time total, and the sync
  result carries Google's own count so the dashboard can say so.
- **Reviews Google stops returning aren't deleted**, because with pagination
  we can't tell "deleted" from "older than the cap". Their content still ages
  out on schedule.

## When it doesn't work

| What you see | What it usually means |
| --- | --- |
| Quota still 0 QPM, 403 on every call | API access isn't approved yet. The credentials are fine; the project isn't. |
| `redirect_uri_mismatch` | The URI on the OAuth client isn't character-for-character `{APP_URL}/oauth/google/callback`. Check `APP_URL` too. |
| "This app is blocked" or an unverified warning | The consent screen is in Testing and this person isn't a test user, or it's published without verification. |
| Connection works, then dies after a week | Testing-mode refresh tokens expire in seven days. Publish and verify. |
| Connected, but no listings | The Google login they picked doesn't manage the profile. They need the account that owns it, or to be added as a manager in Google first. |
| `invalid_grant`, dashboard asks to reconnect | The owner removed our access, changed their password, or the refresh token aged out. Reconnecting is the fix. |
| `PERMISSION_DENIED` on one listing | Access to that listing changed, or it was merged or suspended. Other listings keep syncing. |
| Sync works, notifications never arrive | Almost always the missing Publisher role for `mybusiness-api-pubsub@system.gserviceaccount.com`, or a topic in a different project than the OAuth client. |
| Connection won't save at all | `APP_KEY` is a placeholder or too short, or migration 014 hasn't run. |
