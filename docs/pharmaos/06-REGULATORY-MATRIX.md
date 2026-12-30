# PharmaOS — Regulatory compliance matrix (v0.1)

> **Status: research draft, not legal advice.** Every row marked **VERIFY** must be confirmed against the primary text (the Act, NDA/NDHPA guidelines, regulations) by a Ugandan pharmacy-law advisor and the responsible pharmacist before we rely on it. The sources listed at the end are mostly secondary (news, blogs, academic papers). Software features help a company show compliance; **they do not make a facility, product or company compliant.** Licences, inspections and certificates come from regulators.

## 1. Uganda: the legal ground is shifting in 2026

| Item | What we found | Status | What it means for us |
|---|---|---|---|
| New law | The **National Drug and Health Products Authority Act, 2026** passed its third reading on 26 Mar 2026 and was reported signed by the President. It replaces the National Drug Policy and Authority Act (Cap. 206) and creates the **National Drug and Health Products Authority (NDHPA)**, which takes over from the NDA. | VERIFY commencement date, transition rules and the regulations made under it | `licences.authority` must hold both `NDA` and `NDHPA`. Track the regulations as they come out. Licences issued by the NDA presumably carry over during transition (VERIFY). |
| Scope | Reported to cover medicines, medical devices, health products, cosmetics, herbal medicines and blood products across their life cycle: manufacture, import, export, distribution, storage, advertising, and pharmacovigilance. | VERIFY | Our data model covers products and devices; cosmetics and herbals are out of MVP scope. |
| Licensing | Reported: a licence is needed to manufacture, import, export, distribute or sell. Penalties are reported at up to 10 years in prison or fines up to UGX 200 million for some offences. | VERIFY exact sections | The trade module must refuse orders from buyers without a valid licence on file, and must not let us act as a distributor until **we** hold the licence. |
| GMP | Manufacturers must follow GMP. Until NDHPA issues new rules, NDA's GMP guidelines (described as derived from PIC/S) apply. | VERIFY current guideline edition | The contract manufacturer must hold a valid NDA/NDHPA GMP certificate **for the line and dosage form** used. We store the certificate and expiry, and the system blocks production orders when it has expired. |
| Good storage and distribution (GDP) | Reported mandatory under the new Act. | VERIFY guideline | Warehouse: temperature logs, quarantine and release, FEFO, recall trace, returns, transport conditions. |
| Product registration | Each product sold in Uganda needs marketing authorisation (registration), with a dossier. NDA has used CTD-format dossiers. | VERIFY current dossier guidance and fees | `registrations` table. Sales of an unregistered product are blocked. A registration-in-progress product can be planned but not sold. |
| Pharmacovigilance | Reported as part of the new Act's scope. | VERIFY reporting timelines | `complaints.pv_reportable`, with a manual report to the authority for MVP. |
| Advertising | Reported controlled; prescription-only medicines can't be advertised to the public. | VERIFY | The storefront and Rush Care must not promote prescription-only products to the public (already enforced through the Rx tag in the storefront). |
| Premises: wholesale/distribution | A wholesale licence needs a supervising pharmacist and approved premises. | VERIFY | Hire a responsible pharmacist before trading (see `08-ROADMAP-MVP.md`). |
| Price controls | None found for most products. | VERIFY | None designed in. |
| Tax, e-invoicing | URA EFRIS e-invoicing applies to many VAT-registered businesses. Pharmaceutical supplies have had specific VAT treatment. URA lists local pharmaceutical manufacturers. | VERIFY current rules with a tax advisor | `invoices.efris_ref`; integration later. |
| Data protection | The Data Protection and Privacy Act, 2019 requires registration with PDPO (Personal Data Protection Office), a lawful basis, security, and rules on cross-border transfer. Health data is sensitive. | VERIFY cross-border hosting rules | Rush Care bridge sends aggregates only (no patient data). Register with PDPO. Data processing agreements with partners. Choose a hosting region after advice. |
| Electronic records and signatures | Uganda's Electronic Signatures Act, 2011 and Electronic Transactions Act, 2011 give e-signatures legal standing. GMP expects controls equivalent to EU Annex 11 / US 21 CFR Part 11 practice. | VERIFY what NDA inspectors expect for e-records | Audit trail, e-signature with meaning, time stamps, access control, and validation evidence (see §3). |
| Investment incentives | Government has promoted local manufacture (e.g. preference in public procurement, tax incentives). | VERIFY current incentives | Feeds into the financial model only once confirmed. Currently **not** counted. |

## 2. East African expansion (later; do not plan revenue on these yet)

| Country | Regulator | Notes | Status |
|---|---|---|---|
| Kenya | Pharmacy and Poisons Board (PPB) | Separate registration and import permits; local technical representative needed for foreign MAH | VERIFY |
| Tanzania | Tanzania Medicines and Medical Devices Authority (TMDA); Zanzibar has its own agency | Separate registration | VERIFY |
| Rwanda | Rwanda FDA | WHO maturity level 3 reported (VERIFY); separate registration | VERIFY |
| South Sudan | Drug and Food Control Authority (DFCA) | Capacity constraints; partner-led | VERIFY |
| EAC joint | EAC Medicines Regulatory Harmonisation (MRH): joint assessments and joint GMP inspections | Joint GMP inspections ran from 2016 onwards; one study counted 37 facilities inspected in 2016–2022, with about 65% found compliant. Joint assessment can speed multi-country registration but each country still grants its own approval. | VERIFY current procedure |
| African Medicines Agency | AMA, being set up | Long-term only | Watch |

The data model keeps jurisdiction as data (`authority`, `country`, rules per country) so adding a country is configuration plus validation, not a rewrite.

## 3. What PharmaOS does vs what people and regulators do

| Requirement | Software supports by | Still needs (human / regulator) |
|---|---|---|
| GMP certificate of the manufacturer | Storing the certificate and expiry, blocking orders after expiry | The partner holding a valid certificate; our supplier qualification audit |
| Batch release for sale | Disposition workflow with e-signature and segregation of duties | A licensed responsible pharmacist reviewing the CoA and batch record and taking responsibility |
| Product registration | Tracking dossiers, statuses, expiry; AI drafting help | Regulatory affairs person preparing and submitting; NDA/NDHPA decision |
| GDP | Quarantine/release states, FEFO, temperature logs, recall trace | Qualified premises, calibrated sensors, trained staff, SOPs, inspection |
| Data integrity (ALCOA+) | Audit trail, e-signatures, time sync, append-only ledgers, backups | Procedures, training, periodic review |
| Computerised system validation | URS, risk assessment, test scripts and evidence per release (GAMP 5 risk-based) | QA approving the validation; change control on every release |
| Pharmacovigilance | Complaint intake and PV flag | Pharmacist assessment and reporting to the authority |
| Recall | Batch → dispatch → buyer trace in minutes; notifications | Authority notification decision; the physical retrieval |
| Industrial safety | Read-only telemetry; no automated writes | Validated control systems, interlocks, trained operators, plant safety rules |
| AI use | Evidence, confidence, human approval, logs | A human deciding and being accountable |

## 4. Licences and permits we need, in order (VERIFY all)

| # | What | Needed before | Owner |
|---|---|---|---|
| 1 | Company registration (URSB), TIN (URA) | Anything | Founder |
| 2 | PDPO registration | Holding personal data in PharmaOS or Rush Care | Founder / DPO |
| 3 | Data-sharing agreements with pharmacies (and Rush Care shops' consent) | Using their sales data | Sales + legal |
| 4 | Contract manufacturing agreement + quality agreement with a GMP-certified partner | First production order | Founder + responsible pharmacist |
| 5 | Product registration for each own-brand product (the partner may hold it at first) | First sale | Regulatory affairs |
| 6 | Wholesale / distribution licence + approved warehouse + supervising pharmacist | Distributing ourselves | Responsible pharmacist |
| 7 | Import licence / permits (for APIs or finished goods) | First import | Procurement + regulatory |
| 8 | Own manufacturing licence and GMP certification | Own plant (phase 4+) | Plant QA |

## 5. Sources (secondary unless stated; check the primary text)

- Bioscigen: Uganda's National Drug and Health Products Authority Act 2026: https://bioscigen.com/ugandas-national-drug-and-health-products-authority-act-2026/
- Nile Post: Museveni signs law establishing the NDHPA: https://nilepost.co.ug/health/338325/museveni-signs-landmark-law-establishing-national-drug-and-health-products-authority
- Market Access Africa, regulatory spotlight 24: https://www.marketaccess.africa/blogs/maa-regulatory-spotlight---24
- Overview slides of the NDHPA Act 2026: https://www.slideshare.net/slideshow/comprehensive-overview-of-uganda-s-national-drug-and-health-products-authority-act-2026/288810403
- NIH ClinRegs, Uganda: https://clinregs.niaid.nih.gov/country/uganda
- Frontiers in Medicine (2025), on EAC regulatory performance: https://www.frontiersin.org/journals/medicine/articles/10.3389/fmed.2025.1644446/full
- Journal of Pharmaceutical Policy and Practice (2020), EAC joint GMP inspections table: https://joppp.biomedcentral.com/articles/10.1186/s40545-020-00234-2/tables/3
- The Uganda Standard, Dei BioPharma certification: https://www.ugstandard.com/uganda-biotech-firm-dei-biopharma-secures-key-certification-eyes-commercial-production/
- UNDP, Local pharmaceutical production challenges in Uganda: https://info.undp.org/docs/pdc/Documents/UGA/Local%20pharmaceutical%20production%20challenges%20(1)-1.pdf
- URA, pharmaceutical manufacturers: https://ura.go.ug/en/pharmaceutical-manufacturers/
- Wikipedia, Dei BioPharma: https://en.wikipedia.org/wiki/Dei_BioPharma

Primary texts to obtain: the NDHPA Act 2026 (Uganda Gazette or Parliament), NDA/NDHPA GMP and GDP guidelines, the product registration guidelines, Data Protection and Privacy Act 2019 and Regulations 2021, Electronic Signatures Act 2011, and the EAC MRH joint GMP inspection procedure.
