# Regulatory notes and sources (checked 20 Nov 2026)

These are working notes for software design, not legal advice. Confirm with NDA, the PDPO and a lawyer before launch.

## Medicines and outlets

- Classes: Class A (narcotics) retail only on prescription, supplied by a registered pharmacist or licensed pharmacy; Class B (controlled) group I = prescription-only, group II = pharmacy-initiated (no prescription, registered pharmacist); Class C = licensed (over-the-counter) drugs. Drug shops are restricted to Class C; pharmacies may stock all classes.
  Source: PMC4276013 (study summarising the National Drug Policy and Authority Act, Cap 206). https://pmc.ncbi.nlm.nih.gov/articles/PMC4276013
- Licensing regulations (2014) have sections on preservation of records for Class C shops, records of retail pharmacies, dispensing of prescriptions, and records of wholesale pharmacies.
  Source: National Drug Policy and Authority (Issue of Licences) Regulations, 2014. https://extranet.who.int/cpcd/sites/default/files/public_file_repository/UGA_Uganda_The-National-Drug-Policy-and-Authority-Issue-of-Licenses-Regulations_2014.pdf
- URA guidance: drug shops are lower-tier outlets that should only dispense Class C drugs. https://ura.go.ug/en/pharmacy-and-drug-shops/
- Pharmacies must keep dispensing and wholesale records for stock control and accountability; controlled prescription drugs need a valid prescription. Source: PMC7027211. https://pmc.ncbi.nlm.nih.gov/articles/PMC7027211
- 2026: the Ministry of Health cited a National Drug and Health Products Authority Act, 2026, naming NDA as sole licensing body for drug outlets. **Re-check schedules and record rules under the new Act.** https://allafrica.com/stories/202606260032.html
- Market size: more than 14,000 licensed drug outlets (NDA data reported by The Observer). https://observer.ug/?p=66436

## Personal data

- Data Protection and Privacy Act, 2019 (commenced 3 May 2019); Regulations 2021 (effect 12 March 2021). Regulator: Personal Data Protection Office (PDPO) under NITA-U.
  https://dlapiperdataprotection.com/?c=UG&t=law
- Section 29: the PDPO registers every person or institution collecting or processing personal data. https://www.rsm.global/uganda/node/78
- Special personal data includes health status and medical records (section 9). Same DLA Piper page.
- The Regulations include a form of undertaking not to process or store personal data outside Uganda (Regulation 16(4)) — relevant to cloud hosting choices. https://www.dataguidance.com/notes/uganda-data-protection-overview

## Mobile money

- MTN MoMo API offers a pre-approval flow for recurring debits (customer approves once). https://momoapi.mtn.com/content/html_widgets/i5xpi.html
- First-party MTN/Airtel production access is hard for small developers; aggregators (Pesapal, Yo! Payments, LivePay, Flutterwave, pawaPay) are the practical route.

## Competitors to know

- Maisha Meds: free Android pharmacy POS, nearly 5,000 facilities across Kenya, Nigeria, Tanzania and Uganda; funded by grants (USAID DIV and others). https://solve.mit.edu/solutions/95587
- mPharma (Ghana) — pharmacy network and inventory model.
