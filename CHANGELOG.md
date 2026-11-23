# Changelog

## 2.2.0

Doctrine is the site's choice: the bundle requires no Doctrine package and runs on omnibridge/eloquent as on
omnibridge/doctrine (omnisense/omnibase 7.2, omnibridge/symfony 3.2). Nothing changes in its code.

- `doctrine/orm` and `doctrine/doctrine-bundle` leave `require` (they stay in `require-dev` for the Doctrine half of
  the suite). A site on Doctrine requires them itself, with `omnibridge/doctrine`; one on Eloquent requires
  `omnibridge/eloquent` and makes its tables with `omnibridge:schema:create` (`omnibridge:schema:update --force` after
  an upgrade). `doctrine/collections` (the entities' collections, no ORM) is required; `omnisense/omnibase` `^7.2`, `omnibridge/symfony` `^3.2`; both bridges suggested. The suite's `omnipack/ledger` is `^3.0`, `omnipack/drive` `^2.2`.
- Tested without Doctrine: `tests/WithoutDoctrineTest` boots the bundle on `Base\Testing\PackageKernel`, Doctrine's namespaces
  absent, makes the schema with `omnibridge:schema:create` and writes and reads a buyer.

## 2.0.0

omnibase/estate: property management for omnibase - organisations, buildings and units, associates, leases and tenants, rent calls, receipts and online payment, contractors and work orders, shared ownerships, management and sale mandates, invitations and a private space for each, posting to omnibase/ledger - on omnisense/omnibase 7.0's agnostic repositories (the finder language), any persistence behind them: the rent calls' monthly totals are findValuesBy() with aggregates, the joins deep criteria paths, each query written once and compiled by omnibridge/doctrine or omnibridge/eloquent; writes go through the unit of work.
