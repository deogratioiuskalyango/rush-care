# Clinical content shown in the app

Status of everything below: **NEEDS PHARMACIST REVIEW**. Nothing here ships until a licensed pharmacist signs it off (name, registration number, date).

Keep each prompt under 25 words, in plain English, with room for local-language versions later.

## Antimicrobial sale prompt (draft)

In the app: `resources/lang/en/counter.php` → `amr.prompt`. Shown at the counter only after sign-off, by setting `RUSH_CARE_AMR_PROMPT_APPROVED=true`.

> Antibiotic. Tell the customer to take every dose until finished, even if they feel better. If not better in 3 days, go to a health facility.

Reviewer: ______  Reg. no: ______  Date: ______  Approved ☐  Edited ☐

## Expired stock message (draft)

> Expired — do not sell. Move to the expired box and record it.

Reviewer: ______  Date: ______

## Recalled batch message (draft)

> This batch is recalled by NDA. Do not sell. Keep it aside for return.

Reviewer: ______  Date: ______

## Not allowed in a drug shop (draft)

> Not allowed in a drug shop (Class {class}). Refer the customer to a pharmacy.

Reviewer: ______  Date: ______

## Refer-now prompts

Not in MVP. Add only with pharmacist-written content based on the Uganda Clinical Guidelines.
