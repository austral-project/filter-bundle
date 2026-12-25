# Austral Filter

[![Version](https://img.shields.io/packagist/v/austral/filter-bundle?label=version)](https://packagist.org/packages/austral/filter-bundle)
[![CI](https://github.com/austral-project/filter-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/filter-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/filter-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/filter-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/filter-bundle)](LICENSE)

Builder and mapper to filter austral

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

filter-bundle describes the filters of a list, reads their values from the URL, builds their form with
form-bundle and applies them to a Doctrine query. The values live in the URL
(`?filters[default][name]=foo`): a filtered list can be shared, bookmarked and paginated, and the back
button of the browser works. Nothing is stored in the session.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3

## Installation

```bash
composer require austral/filter-bundle
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\FilterBundle\AustralFilterBundle::class => ['all' => true],
];
```

The bundle has no configuration.

## Usage

### Describe the filters

```php
use Austral\FilterBundle\Filter;
use Austral\FilterBundle\Mapper\FilterMapper;

$mapper = $filterMapperFactory->create('pages', ['translation_domain' => 'austral'], function (FilterMapper $mapper): void {
    $mapper->filter('default')
        ->add(new Filter\TextFilter('name'))
        ->add(new Filter\ChoiceFilter('type', ['choices' => ['choices.type.text' => 'text', 'choices.type.image' => 'image']]))
        ->add(new Filter\BooleanFilter('isEnabled', ['empty' => true]))
        ->add(new Filter\EntityFilter('category', ['class' => Category::class]))
        ->add(new Filter\RangeFilter('created', ['property_path' => 'createdAt']))
        ->end()
      ->filter('homepage')
        ->add(new Filter\TextFilter('name'));
});
```

A mapper holds groups of filters (`filter('default')`, `filter('homepage')`): one form and one set of URL
parameters per list. The factory (`austral.filter.mapper_factory`) dispatches `FilterEvents::CONFIGURE_BEFORE`,
calls the closure, then dispatches `FilterEvents::CONFIGURE_AFTER`.

### Read the values and filter the query

```php
$state = $filterHandler->handle($mapper, $request);           // austral.filter.handler

$queryBuilder = $repository->createQueryBuilder('root');
$filterApplier->apply($queryBuilder, $state->getCriteria('default')); // austral.filter.doctrine_applier
```

The handler submits the form of each group with its URL parameters. Only the valid fields give a value: a
malformed date, an unknown choice or an unknown id is ignored, and so is a filter that no longer exists (an old
bookmark). `FilterState` gives the values
(`getValues()`, `getValue()`, `hasValues()`), the criteria (`getCriteria()`) and the forms (`getForm()`) of
each group.

`FilterEvents::CRITERIA` (`CriteriaEvent`) gives the criteria of a group before they are applied: a listener
can add, change or remove some (a domain, a status...).

### Render

```php
$views = $filterViewBuilder->build($state, $request);         // austral.filter.view_builder
```

The bundle has no template: it builds the view of each group (see [View contract](#view-contract)), and the
markup is the filter theme of [austral/design-bundle](https://github.com/austral-project/design-bundle):

```twig
{{ include('@AustralDesign/filter/austral-filter.html.twig', {filter: views.default}) }}
<twig:Austral:Filter filter="{{ views.default }}"/>
```

The form is sent with GET, without CSRF token (it changes nothing). Its fields are rendered by the form
theme of the design system. The other
query parameters (sort, other groups) are kept as hidden fields; the reset parameters (`page` by default)
are dropped when a filter changes.

## Filters

Common options:

| Option | Default | |
|---|---|---|
| `label` | `fields.{name}.entitled` | Translation key, `false` for none |
| `property_path` | the name | Path from the filtered entity: `category.name` joins `category` |
| `field_options` | `[]` | Options of the form-bundle field (`placeholder`, `size`, `form_options`...) |
| `visible` | `true` | A hidden filter is neither rendered nor read |
| `format` | `null` | `Closure(value): string`, the value displayed in the active filters |

The name of a filter is its field name and its URL parameter: letters, digits and `_` only.

| Filter | Field | Criteria | Specific options |
|---|---|---|---|
| `TextFilter` | TextField | `LIKE %…%`, `%` and `_` searched as such | `operator` (`contains`, `equal`, `starts_with`, `ends_with`), `case_sensitive` (`false`) |
| `ChoiceFilter` | SelectField / ChoiceField | `=`, or `IN` when multiple; `0` and `"0"` are values | `choices` (required, label => value), `multiple`, `widget` (`select`, `choice`), `placeholder` (`filter.all`), `translate_choices` (`true`; `false`: labels shown as they are, options and chip) |
| `EntityFilter` | EntityField | `=` / `IN` on the association, the URL holds the ids | `class` (required), `multiple`, `choice_label` (property path, or callable as in `EntityType`: the label in the field and in the active filters, the text of the entity by default), `query_builder`, `placeholder`; never shows the create / edit buttons of `EntityField` (`allow` forced to `false`) |
| `BooleanFilter` | SelectField | `= true`, `= false`, `IS NULL` with `empty` | `empty` (`false`), `yes_label`, `no_label`, `empty_label`, `placeholder` |
| `DateFilter` | DateField | the whole day: `>= day 00:00` and `< next day 00:00` | `display_format` (PHP format in the active filters; by default the format of the field: `d/m/Y`, or `Y-m-d` with `'field_options' => ['date_format' => 'yyyy-MM-dd']`) |
| `RangeFilter` | two fields `{name}_from` / `{name}_to` in a group | `>= from`, `<= to` (dates: `< to + 1 day`) | `type` (`date`, `number`), `from_label`, `to_label`, `display_format` (as `DateFilter`) |
| `SearchFilter` | TextField | one text in several properties, OR between them | `properties` (required), and the options of `TextFilter`; label `filter.search.entitled` |
| `EnumFilter` | SelectField / ChoiceField | a `ChoiceFilter` on the cases of a backed enum, compared by backing value | `enum` (required), `label_prefix` (label `{prefix}{value}`, the case name without), `cases` |
| `NumberFilter` | NumberField | a number with an operator, `0` is a value | `operator` (`=` by default, `<>`, `>`, `>=`, `<`, `<=`) |
| `ExistsFilter` | SelectField | set: `IS NOT NULL`, not set: `IS NULL`; on a collection `IS NOT EMPTY` / `IS EMPTY` | `yes_label`, `no_label`, `placeholder` |
| `PeriodFilter` | SelectField | a period from today: `>= first day 00:00` and `< day after the last 00:00` | `periods` (today, yesterday, last_7_days, last_30_days, this_week, last_week, this_month, last_month, this_year, last_year), `label_prefix` (`filter.period.`), `now` (`Closure(): DateTimeInterface`, for tests) |

A filter of your own extends `Filter`: `buildForm()` adds its fields, `normalize()` turns the submitted data
into its value (null when unused), `criteria()` gives its criteria, `display()` its active values.

## Criteria and Doctrine

A filter gives conditions, not DQL: `Criterion` objects (path, `Operator`, value, case insensitive) and
`CriteriaGroup` objects (`CriteriaGroup::or(...)`, `CriteriaGroup::and(...)`, groups included). The
`DoctrineFilterApplier` applies them to a `QueryBuilder`, AND between them:

- the path is checked against the mapping of the root entity (unknown field or association: exception);
- each single-valued association of the path is left-joined once (`austral_filter_category`...), an
  existing join on the same association is reused;
- from a collection (one-to-many, many-to-many) on, the condition is an `EXISTS` subquery: an item that
  matches through several elements of the collection is found once and the count of the pagination stays
  right (`translates.title`, `tags.name`); on a collection itself, `IS NULL` / `IS NOT NULL` become
  `IS EMPTY` / `IS NOT EMPTY` and `=` / `IN` compare its elements;
- every value is a parameter with a unique name, typed from the mapping of the field;
- a text searched in a field that is not a text (`LIKE`, case insensitive comparison, or `=` between a number and a
  text that is not one) is compared with the text of the field, `CONCAT(field, '')`: `6` finds the prices 6 and 16.
  A date is compared as the database writes it (`2026-11-25`);
- `IN` takes an array (with booleans or dates, it becomes one `=` per value, OR between them), `IS NULL` / `IS NOT NULL` take no value, `LIKE` escapes with `!`
  (`DoctrineFilterApplier::escapeLike()`);
- a case insensitive criterion compares `LOWER()` of the field.

## Mapper options

| Option | Default | |
|---|---|---|
| `parameter` | `filters` | URL parameter: `filters[group][field]` |
| `translation_domain` | `messages` | Domain of the labels and of the form |
| `reset_parameters` | `['page']` | Parameters removed when a filter changes |

## View contract

```text
views[group]: name, id ({mapper}-filter-{group}), label, translation_domain, form (FormView), action,
              preserved[]: name, value (hidden fields),
              active[]:    filter, fields, label, label_parameters, value (string or list), translate_value, remove_url,
              has_values, clear_url
```

## Theme

The filter theme is in austral/design-bundle (`@AustralDesign/filter/austral-filter.html.twig`, blocks in
`filter/blocks.html.twig`). To change the markup, extend it and override the blocks you need:

```twig
{% extends '@AustralDesign/filter/austral-filter.html.twig' %}

{% block austral_filter_active_item %}
  {% set values = active.value is iterable ? active.value : [active.value] %}
  {% if active.translate_value %}
    {% set values = values|map(value => value|trans({}, domain)) %}
  {% endif %}
  <li>{{ active.label|trans({}, domain) }}: {{ values|join(', ') }} <a href="{{ active.remove_url }}">×</a></li>
{% endblock %}
```

Translation keys used by the filters and the theme: the labels, `filter.title`, `filter.all`,
`filter.submit`, `filter.clear`, `filter.remove` (`%label%`, `%value%`), `filter.boolean.yes`,
`filter.boolean.no`, `filter.boolean.empty`, `filter.search.entitled`, `filter.exists.yes`,
`filter.exists.no`, `filter.period.{period}`.

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |
| 3.1    | 5.4 / 6.4 | ≥ 8.0 | `3.1` (maintenance) |

See the [CHANGELOG](CHANGELOG.md) and, to upgrade from 3.1, [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).
