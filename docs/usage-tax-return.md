---
title: The rental income return
order: 45
---

# The rental income return

A property company that is not liable to corporate tax (an SCI à l'IR in France) declares its rental income each
year, and each associate carries their share onto their own return. estate works the return out from what it
knows - the rents received, the books, the loans, the associates - as a worksheet to copy into the
administration's online form, box by box, and gives each associate their statement.

## A form of the ledger's tax returns

The return is one of omnipack/ledger's tax returns ([its documentation](https://github.com/glitchr-omnisense/omnipack-ledger/blob/main/docs/usage-tax-returns.md)):
the ledger keeps the concept - `Base\Ledger\Tax\TaxFormInterface`, `TaxForms`, the entity `TaxReturn`
(`ledger_tax_return`), the pages on the book, the buttons on the deadline - and estate brings the form, its figures
and its templates. The whole feature needs omnipack/ledger with its tax returns (`Tax\` and the statement's page are
loaded only then).

- The book of an organisation (`Organisation::$bookId`) files it when the organisation is in France
  (`Organisation::$country`, ISO 3166-1 alpha-2, `FR` by default, « Pays » on the company's screen); any other
  book: no « Déclarations fiscales » button, a 404 on the return's pages.
- Its key and obligation are `fr.2072`; the book's company is known by its organisation's SIREN (`sirenOf()`), the
  book itself carrying none.

## France: the CERFA 2072-S

`Base\Estate\Tax\France\RentalIncomeReturn` (key `fr.2072`, document « CERFA 2072 »):

- **`Form2072`** - the form as data, per millésime (the 2026 one for 2025's income): cadre VII's lines 1 to 23 and
  their formulas (5 = 1+2+3+4; 16 = 6+7+8+9+10+11+12+13-14+15; 18 = 5-16-17; 21 = 18+19-20; 23 = 21+22; 9 bis is part
  of 9), page 1's boxes R1-R5, cadre IX's lines A-E and the associate's 2044 lines (111, 112, 112 bis, 113, 114),
  then the 2042's boxes 4BA-4BD; cadre IV's nature and deduction codes. A year whose millésime is not published yet
  takes the latest one, said so on the worksheet.
- **The accounts** (the SCI chart of omnipack/ledger) feed the lines by the longest prefix: 706, 7083 → 1 (but see
  below); 7088, 758, 791 → 3; 611, 6226, 6227, 641, 645 → 6; 616 → 8; 615 (6152), 6063 → 9; 635, 63512 → 12; 614 → 13;
  6611 → 17. Not carried, with their reason: 708 (charges recovered from the tenants), 6061 (recoverable
  utilities: line 10 only when not recovered, typed), 6064, 6231, 625, 626, 627 (6278), 6354 (covered by line 7's
  flat amount), 76 (cadre III, R6), 67/77 (R7/R8), 68/78, 654, 658, 695, 6615 (cadre IX line 24), 21/23 (fixed assets:
  works capitalised are listed, never deducted - typed on line 9 when deductible), any other account of class 6 or 7.
- **Cash basis**: line 1 is the rent part of the `Payment`s of the organisation's homes paid in the year (each
  payment split in its call's proportions of rent, charges and VAT; the parts of a call's payments add up
  exactly); a rent posted straight against the bank (an entry with a 51/53 line, not from estate) is received
  too; the rents the books called (estate's `VT` entries) are not carried. The charges received are the
  tenants' recoverable charges: neither a receipt nor a deduction.
- **By building**: a line of the books goes to its `building` dimension, or to its `unit`'s building; a home in
  no building is its own column. A line naming none is shared out pro rata of the rents received
  (`ChargeAllocation`, to the cent, the largest remainders first; by premises when nothing was received) and listed,
  with the bank review to give it its building.
- **Line 7**: 20 € per premises - `Building::$premises`, else the number of its homes that are the company's.
- **Line 17**: the interest the `Loan`s give for the year (`Loan::$interests`, year => cents, typed from the
  lender's yearly statement); a loan without a building is shared out; no loan giving any: account 6611.
- **Left out**: the homes of a shared ownership (`Ownership`) and those managed under a mandate running in the
  year - and the books' lines carrying an `ownership` or `owner` dimension.
- **Typed over a box** (the ledger's `TaxReturn::$overrides`, line => column => cents): replaces the computed amount, both shown;
  formulas worked out again. Lines 2, 4, 9 bis, 10, 11, 14, 15, 19, 20, 22 are typed only.
- **The gap** to the accounting result: what is not carried (account, reason, amount, effect) and what is
  carried but not in the books (the rents received, line 7, the loans): the accounting result plus every effect is
  the computed line 23.
- **Euros** only when presented: each cell rounded as the form takes it, the formulas and the total from the
  rounded cells, as the online form adds them.
- **The associates** (`AssociateShare`): the shares held on 31 December (an associate who left during the year
  holds none then; `Associate::$leftOn`), lines A-E by their shares, in cents and in euros, adding up exactly to
  the company's lines. Whoever came in (`since`) or left during the year is flagged « à voir avec
  l'expert-comptable »: the form gives no rule to share a year out by dates. Closing the return freezes the
  holdings (`snapshot()`: `TaxReturn::$snapshot['holdings']`); reopening lets them follow the associates again.

With omnipack/company, the deadline `france|fr.2072|2025-01-01/2025-12-31` (omnistate/france's, due in May 2026 for
the income of 2025: the key's period is the income's year) gets the buttons « CERFA 2072 » and « Relevés des
associés » (the ledger's `TaxDeadlineDocuments`, the second one the worksheet's `#associates` section: `sections()`),
on the book of the organisation carrying its SIREN.

## The pages

The ledger's, on the book's CRUD (« Déclarations fiscales », `LEDGER_MANAGE`): `Book\TaxReturn`
(`/admin/books/{id}/tax-return?form=fr.2072&year=`, `&format=pdf`), `Book\AdjustTaxReturn` (the amounts typed,
`overrides[line][column]`, « 1 234,56 ») and `Book\CloseTaxReturn` (close, reopen). Estate's templates draw them
(`@Estate/tax/fr/worksheet.html.twig`, `pdf.html.twig`): page 1, the buildings, the boxes by building and their total
with each amount's source linked to the general ledger (`?account=&dimension[building]=`), the amounts shared out,
the gap, the fixed assets, the associates and their statements. Every amount in euros is written one way
(`_macros.html.twig`: « 1 860 € », « 0 € »).

An associate's statement is estate's own page, on the companies' CRUD (`OrganisationCrudController`), `ROLE_ADMIN`:

| Action | Path | |
|---|---|---|
| `associateStatement` | `/admin/organisations/{slug}/tax-return/statement?year=&associate=` (GET) | an associate's statement, PDF (`Receipts::htmlToPdf()`, dompdf; the printable page without it) |

The worksheet's associates' section links each one (`admin_url()` of the organisation's CRUD, by its slug).

## The bank review's buildings

`Base\Estate\Ledger\BuildingDimensionLabeler` (with an omnipack/ledger whose review offers dimensions,
`DimensionChoicesInterface`): the axis `building` - the buildings of the organisation whose book it is - and, on the
axis `unit`, its homes that are in no building (such a home is its own building for the return). Its name
`dimension.building` is in the `ledger` domain estate ships.

## Data

- The return itself: the ledger's `ledger_tax_return` (book, form `fr.2072`, the year's 1 January → 31 December,
  overrides, snapshot with the frozen `holdings`, closedAt).
- `estate_loan` (`Loan`, CRUD « Emprunts », `LoanCrudController`): organisation, building, lender, started_on,
  amount, account, interests (JSON).
- `estate_organisation.country`, `estate_associate.left_on/address/postcode/city`,
  `estate_building.premises/deduction_code/nature`.
