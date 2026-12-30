# WhatsApp message templates

Drafts for approval in Meta Business Manager. 🧑 Human task 9: submit them, then put the approved template names in the WhatsApp provider's config. Until then the app uses the `log` provider and nothing is sent.

Meta's rules that shape these drafts:
- Variables are `{{1}}`, `{{2}}`… and can't contain new lines, tabs or more than 4 spaces in a row. So each fact has its own line in the template with one variable.
- Category **Utility**: the owner asked for the summary; it isn't marketing.
- Language: English (`en`). Add Runyoro-Rutooro or Luganda later as separate templates.

## 1. `rc_evening_summary` (to the shop owner)

```
Rush Care: {{1}}, {{2}}
Sales: {{3}}, total {{4}}
Cash {{5}} · MoMo {{6}} · Credit {{7}}
{{8}}
{{9}}
Reply STOP to stop these messages.
```

| Variable | Filled from (`EveningSummary::build`) | Example |
|---|---|---|
| 1 | shop name | Kasese Road Drug Shop |
| 2 | business date, `j M` | 15 Dec |
| 3 | `sales_count` | 23 |
| 4 | `sales_total`, formatted | UGX 412,000 |
| 5 | `cash`, formatted | UGX 250,000 |
| 6 | `momo` (MTN + Airtel), formatted | UGX 150,000 |
| 7 | `credit`, formatted | UGX 12,000 |
| 8 | the cash-count line from `summary.cash_*` | Cash counted UGX 253,000. Short by UGX 2,000. |
| 9 | the remaining lines joined with ` · ` (voids/discounts, low stock, expiring, owed, sync warning), or `Nothing else to report.` | Voids 2 · Low stock: ORS, Zinc · Customers owe UGX 120,000 |

Sample for approval:

> Rush Care: Kasese Road Drug Shop, 15 Dec
> Sales: 23, total UGX 412,000
> Cash UGX 250,000 · MoMo UGX 150,000 · Credit UGX 12,000
> Cash counted UGX 253,000. Short by UGX 2,000.
> Voids 2 (UGX 15,000) · Low stock: ORS, Zinc · Customers owe UGX 120,000
> Reply STOP to stop these messages.

If the template is refused or the send fails, the app sends the SMS fallback (`EveningSummary::sms`, at most 306 plain characters = 2 segments).

## 2. `rc_credit_reminder` (to a credit customer, only with recorded consent)

```
{{1}}: Hello {{2}}, your balance is {{3}}. Please pay when you next visit. Reply STOP to stop.
```

Variables: shop name, customer first name, balance (`UGX 7,000`). The app refuses to send without `consent_sms_at` (see `CreditBook::reminderBlock`; tested in `OwnerControlTest`). A STOP reply must withdraw consent: 🧑 wire the provider's inbound webhook to `OwnerControlService::setConsent(..., false)` when the WhatsApp/SMS provider is chosen.
