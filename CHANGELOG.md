# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

The bundle is rewritten for 4.0: the filters are definitions, their values are read from the URL instead of
the session, their form is built with the new form-bundle and they give criteria applied to Doctrine by
`DoctrineFilterApplier`. See UPGRADE-4.0.

### Added

- `ChoiceFilter` option `translate_choices` (`true` by default): `false` for labels shown as they are (values of the data), in the options of the field (`choice_translation_domain`) and in the chip.
- `FilterMapperFactory` (`austral.filter.mapper_factory`): creates a filter mapper between the events
  `FilterEvents::CONFIGURE_BEFORE` and `FilterEvents::CONFIGURE_AFTER`
- `FilterHandler` (`austral.filter.handler`): reads the values of the filters from the query parameters
  `filters[group][field]` and gives a `FilterState` (values, criteria, forms by group); an invalid value is
  ignored
- `CriteriaEvent` (`FilterEvents::CRITERIA`) to change the criteria of a group before they are applied
- `Criterion`, `Operator` and `CriteriaGroup` (AND / OR): a filter gives conditions, not DQL
- `DoctrineFilterApplier` (`austral.filter.doctrine_applier`): unique parameter names, typed parameters,
  joins added once and existing joins reused, `EXISTS` subquery on collections (an item is found once, the
  count stays right), `IS EMPTY` on collections, `IN` with an array, `IS NULL`, `LIKE` with escaping, case
  insensitive comparison, path checked against the mapping
- `FilterViewBuilder` (`austral.filter.view_builder`): view contract of each group, with the active values,
  the URL that removes each of them and the URL that clears the group
- `BooleanFilter` (all / yes / no, and not set with the option `empty`) and `EntityFilter`
- `SearchFilter` (one text in several properties), `EnumFilter` (choices from a backed enum),
  `NumberFilter` (a number with an operator), `ExistsFilter` (set / not set, empty or not for a
  collection) and `PeriodFilter` (today, last 7 days, this month...)
- Tests (filters, criteria, mapper, factory, handler, Doctrine on SQLite, view builder, container)

### Changed

- **BREAKING** `DateFilter` and `RangeFilter` show the dates of the active filters in the format of their field:
  `d/m/Y` by default instead of `Y-m-d`, `Y-m-d` when `field_options.date_format` is `yyyy-MM-dd`. The option
  `display_format` still takes precedence
- `EntityFilter` shows the active entities with its option `choice_label` (property path or callable) instead of
  always `__toString()`; requires `symfony/property-access`
- **BREAKING** The protected helper methods are no longer static: `Filter::stringify()` and `chip()`. A subclass that overrides one of them declares it without `static`.
- **BREAKING** Every PHP file is in strict mode (`declare(strict_types=1)`): a scalar of the wrong type given to a method of the bundle (an `int` for a `string`, a numeric string for an `int`…) throws a `TypeError` instead of being converted
- The filter mapper is no longer a shared service: create one per page with the factory
- The values are read from the URL (form sent with GET, no CSRF token), not stored in the session
- The filter types are renamed `TextFilter`, `ChoiceFilter`, `DateFilter`, `RangeFilter`, their options are
  flat (`property_path`, `operator`, `field_options`, `format`...)
- The form of a filter is built with the new form-bundle API (`FormMapper`, `AustralFormType`)
- A range is two fields `{name}_from` and `{name}_to` in a group instead of a `MultiField`
- Text search is case insensitive by default
- Explicit services: no autowiring, no autoconfiguration, private services and public aliases
- The sources are in `src/`
- `EntityFilter` never shows the create / edit buttons of `EntityField`: its option `allow` is always
  `{create: false, edit: false}`, even with `field_options` (requires an up-to-date form-bundle 4.x, where
  `EntityField` has the option `allow`)
- Structure recommended by Symfony: `config/` at the root of the package (`AustralFilterBundle::getPath()`)

### Fixed

- A text search on a field that is not a text (number, date...) found nothing: the pattern was bound with the type of
  the field. It is now compared with the text of the field
- `IN` with booleans or dates found nothing: each value is now bound with the type of the field
- A URL with a filter that no longer exists showed the error "This form should not contain extra fields"
- The default title of a group used the key `filters.title`, the theme and the README `filter.title`
- In 4.x the filters were never submitted nor kept: `setRequest()` replaced the `RequestStack` of the
  constructor but was never called
- Two ranges in the same list used the same parameters `:from` and `:to`
- A choice or a boolean equal to `0` or `false` was ignored
- The condition `IN` was sent as one string `"(a,b)"`
- A choice of an entity was compared with `__toString()` and the entity was stored in the session
- A filter on a path with a dot gave an invalid parameter name
- A date filter (`= Y-m-d`) found nothing on a datetime column; the end of a date range excluded its day
- `%` and `_` typed in a text filter were wildcards
- A filter on a collection (left join) listed an item once per matching element and broke the count
- `getChildrenConcat()` read an option that did not exist

### Removed

- `FilterMapper::setRequest()`, `setSession()`, `setEntityManager()`, `setKeyname()`, `execute()`, `save()`,
  `cleanFilters()` and the session `austral_filters`
- `Filter` as an entity, `Filter::generateQueryBuilder()`, `FilterType`, `FilterTypeInterface` and its
  `CONDITION_*` constants, `StringType`, `StringChoiceType`, `FilterFormType` (old), `FilterEvent`
  (`austral.event.filter_mapper.end`) and `FilterSubscriber`
- The options `formField`, `query`, `value.render`, `value.transform`, `range_conditions`
- The dependencies on `austral/tools-bundle` and `austral/list-bundle`, and the template path and translation
  domain of admin-bundle written in the bundle
- The templates: the bundle only builds the view (`FilterViewBuilder`), the markup is the filter theme of
  austral/design-bundle (`@AustralDesign/filter/austral-filter.html.twig`, component `Austral:Filter`)

## [3.1.0] - 2022-09-17

- Updated bundles version to 3.1

## [3.0.0] - 2021-02-10

- Created new repository and new branch in to Github
- Changed the project License to the MIT
- Writing and publish documentation
- Add to Packagist Service for installation with composer

## 2.x and 1.x

These versions were not open source and have no public documentation.

[Unreleased]: https://github.com/austral-project/filter-bundle/compare/v3.1.1...4.x
[3.1.0]: https://github.com/austral-project/filter-bundle/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/austral-project/filter-bundle/releases/tag/v3.0.0
