# Changelog

## Unreleased

The rental income return of a company at income tax - France's CERFA 2072-S - worked out from the rents received and
the books, by building, with each associate's statement ([The rental income return](docs/usage-tax-return.md)): a
form of omnipack/ledger's tax returns, which keep the return (`ledger_tax_return`), its pages on the company's book
(« Déclarations fiscales ») and its buttons on the deadline.

- `Base\Estate\Tax\France`: `RentalIncomeReturn` implements `Base\Ledger\Tax\TaxFormInterface` (key and obligation
  `fr.2072`, « CERFA 2072 »; the book of an organisation in France - `Organisation::$country`, `FR` by default -, known
  by its organisation's SIREN; `compute()` of a ledger's `TaxReturn` or of an organisation and a year; the close
  freezes the associates' holdings in the return's snapshot; the associates' section linked from the deadline as
  « Relevés des associés »): the cash basis, the charges by `building` or `unit` dimension, those naming no building
  shared out pro rata of the rents (`ChargeAllocation`), 20 € per premises, the loans' interest or 6611, the homes of
  a shared ownership or under a mandate left out, what is not carried and its effect on the result. `Form2072` (the
  boxes per millésime, the accounts feeding each line, the longest prefix deciding), `RentalIncomeFigures`,
  `AssociateShare` (lines A-E on 31 December, an associate who came in or left during the year flagged). Its
  templates (`templates/tax/fr`) draw the ledger's pages; every amount in euros is written one way (« 0 € » in the
  PDFs too).
- `Controller\Admin\Organisation\AssociateStatement` (`#[CrudAction]` on the companies' CRUD, `ROLE_ADMIN`): an
  associate's statement as a PDF, linked from the worksheet by the company's slug.
- The whole feature needs omnipack/ledger with its tax returns: `Tax\` and the statement's page are loaded only then.
- `Entity\Loan` (`estate_loan`, « Emprunts », `LoanCrudController`: the interest paid each year).
  `Organisation::$country`; `Associate::$leftOn`, `$address`, `$postcode`, `$city`; `Building::$premises`,
  `$deductionCode`, `$nature` - on their screens. The site generates the migration.
- `Ledger\BuildingDimensionLabeler`: the bank review offers the company's buildings (axis `building`, `dimension.
  building` in the `ledger` domain estate now ships) and its homes in no building (axis `unit`) - with an
  omnipack/ledger offering dimensions (`DimensionChoicesInterface`).
- `PaymentRepository::receivedBetween()`. `omnipack/admin` `^2.2` (`#[CrudAction]` classes).

## 2.2.0

Doctrine is the site's choice: the bundle requires no Doctrine package and runs on omnibridge/eloquent as on
omnibridge/doctrine (omnisense/omnibase 7.2, omnibridge/symfony 3.2). Nothing changes in its code.

- `doctrine/orm` and `doctrine/doctrine-bundle` leave `require` (they stay in `require-dev` for the Doctrine half of
  the suite). A site on Doctrine requires them itself, with `omnibridge/doctrine`; one on Eloquent requires
  `omnibridge/eloquent` and makes its tables with `omnibridge:schema:create` (`omnibridge:schema:update --force` after
  an upgrade). `doctrine/collections` (the entities' collections, no ORM) is required; `omnisense/omnibase` `^7.2`, `omnibridge/symfony` `^3.2`; both bridges suggested. The suite's `omnipack/ledger` is `^3.0`, `omnipack/drive` `^2.2`.
- Tested without Doctrine: `tests/WithoutDoctrineTest` boots the bundle on `Base\Testing\PackageKernel`, Doctrine's namespaces
  absent, makes the schema with `omnibridge:schema:create` and writes and reads a buyer.

Also released as 2.1.1, from the 2.1.x branch:

The company's deadlines leave the bundle for omnipack/company (`Base\Company\Entity\Deadline`, table
`company_deadline`), where they gain reminders to the administrators and a dashboard card.

- `Base\Estate\Entity\Deadline` (table `estate_deadline`) and `DeadlineCrudController` (`/admin/deadlines`) are
  removed. A site keeps its rows by copying them into `company_deadline` before dropping `estate_deadline`, each
  organisation becoming its SIREN (`siren`), then registers omnipack/company.
- The associates' page (`/associes`) reads omnipack/company's `Deadlines::of()` for the organisation's SIREN, with
  the deadlines carrying no SIREN (the site's own company); without omnipack/company (a `suggest`) the panel is left
  out.

## 2.0.0

omnibase/estate: property management for omnibase - organisations, buildings and units, associates, leases and tenants, rent calls, receipts and online payment, contractors and work orders, shared ownerships, management and sale mandates, invitations and a private space for each, posting to omnibase/ledger - on omnisense/omnibase 7.0's agnostic repositories (the finder language), any persistence behind them: the rent calls' monthly totals are findValuesBy() with aggregates, the joins deep criteria paths, each query written once and compiled by omnibridge/doctrine or omnibridge/eloquent; writes go through the unit of work.
