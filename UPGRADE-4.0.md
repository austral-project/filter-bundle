# Upgrade from 3.1 to 4.0

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3

## Update the dependencies

```diff
- "austral/filter-bundle": "^3.1"
+ "austral/filter-bundle": "^4.0"
```

All `austral/*` packages must be upgraded to `^4.0` at the same time.

## Breaking changes

### The filter mapper is created by a factory

The service `austral.filter.mapper` (shared, with a state) is removed, with `setKeyname()`, `setEntityManager()`,
`setRequest()`, `setSession()`, `execute()`, `save()` and `cleanFilters()`.

Before:

```php
$filterMapper = $container->get('austral.filter.mapper')->setKeyname('pages')->setEntityManager($entityManager);
$filterMapper->filter('default')->add(new FilterType\StringType('name'));
$filterMapper->execute();
$queryBuilder = $filterMapper->filter('default')->generateQueryBuilder($queryBuilder);
```

After:

```php
$mapper = $container->get('austral.filter.mapper_factory')->create('pages', ['translation_domain' => 'austral'], function (FilterMapper $mapper): void {
    $mapper->filter('default')->add(new Filter\TextFilter('name'));
});
$state = $container->get('austral.filter.handler')->handle($mapper, $request);
$container->get('austral.filter.doctrine_applier')->apply($queryBuilder, $state->getCriteria('default'));
$views = $container->get('austral.filter.view_builder')->build($state, $request);
```

### The values are in the URL

The values are no longer stored in the session (`austral_filters`): they are the query parameters
`filters[group][field]`, the form is sent with GET and has no CSRF token. A filtered list can be shared and
paginated. To clear a filter, follow its `remove_url`; to clear a group, its `clear_url` (the route
`austral_admin_module_filter_delete` and `cleanFilters("field:subkey")` are no longer needed). The pages that
link to a list keep its filters by keeping its query string (admin-bundle remembers the last URL of each list).

### Filter types

| 3.1 | 4.0 |
|---|---|
| `FilterType\StringType('name')` | `new TextFilter('name')` |
| `StringType` with `'query' => ['condition' => '=']` | `new TextFilter('name', ['operator' => TextFilter::EQUAL])` |
| `FilterType\StringChoiceType('type', $choices)` | `new ChoiceFilter('type', ['choices' => $choices])` |
| `StringChoiceType` with `formField.class` `SelectField` / `ChoiceField` / `EntityField` | `'widget' => 'select'` / `'choice'`, or `new EntityFilter('category', ['class' => Category::class])` |
| `FilterType\DateType('created')` | `new DateFilter('created')`: the whole day |
| `FilterType\RangeType('updated')` | `new RangeFilter('updated')`, `'type' => RangeFilter::TYPE_NUMBER` for numbers |
| choices `0 => 'No', 1 => 'Yes'` on a boolean | `new BooleanFilter('isEnabled')` (`'empty' => true` for not set) |
| choices built from an enum | `new EnumFilter('status', ['enum' => Status::class, 'label_prefix' => 'choices.status.'])` |
| several `StringType` searched one by one | `new SearchFilter('search', ['properties' => ['name', 'keyname']])` (OR) |
| `::create($fieldname, ...)` | `new XxxFilter($name, $options)` |
| `formField.options` | `field_options` |
| `query.alias` + `query.fieldname` | `property_path` (`category.name`) |
| `query.condition` | `operator` of `TextFilter`; the other filters choose their operator |
| `query.parameter_format` | Removed: `LIKE` patterns are built and escaped by `TextFilter` |
| `value.render` | `format` (value displayed in the active filters) |
| `value.transform` | Removed: write a filter of your own (`normalize()`) |
| `range_conditions` | Removed: a range is `>= from AND <= to` |
| `getRenderValue()`, `getValue()`, `setValue()` | `FilterState::getValues()` / `getValue()`, `Filter::display()` |

The name of a filter must contain only letters, digits and `_`; use `property_path` for a path.

The choices of `ChoiceFilter` are `label => value`, as in 3.1 and in Symfony. The value `0` is now applied.

A text search is case insensitive by default (`'case_sensitive' => true` to compare as in 3.1) and `%` / `_`
are searched as such.

A range is two fields `{name}_from` and `{name}_to` in a group, with the labels
`fields.{name}.from.entitled` and `fields.{name}.to.entitled` (as in 3.1).

The dates of the active filters (`DateFilter`, `RangeFilter`) are shown in the format of their field: `d/m/Y`, or
`Y-m-d` with `'field_options' => ['date_format' => 'yyyy-MM-dd']`. Set `display_format` for another format:

```php
new DateFilter('created', ['display_format' => 'Y-m-d']);
```

### Criteria instead of DQL

`Filter::generateQueryBuilder()` is removed. The filters give `Criterion` objects, applied by
`DoctrineFilterApplier::apply($queryBuilder, $criteria)`. The joins are named `austral_filter_{association}`
when the query has no join on the association yet. A path through a collection (`translates.title`) is an
`EXISTS` subquery instead of a join: an item is no longer listed once per matching element. To add a condition to every filtered query, listen to
`FilterEvents::CRITERIA`.

### Events

| 3.1 | 4.0 |
|---|---|
| `FilterEvent::EVENT_AUSTRAL_FILTER_END` (`austral.event.filter_mapper.end`) | `FilterEvents::CRITERIA` (`austral.filter.criteria`, `CriteriaEvent`) |
| — | `FilterEvents::CONFIGURE_BEFORE` / `CONFIGURE_AFTER` (`FilterMapperEvent`) |
| `FormEvent::EVENT_AUSTRAL_FORM_*` dispatched for each filter form | Removed |

### Services

| 3.1 | 4.0 |
|---|---|
| `austral.filter.mapper`, `Austral\FilterBundle\Mapper\FilterMapper` | `austral.filter.mapper_factory` |
| `austral.filter.event_subscriber` | Removed |
| `austral.filter.form.type` | `Austral\FilterBundle\Form\FilterFormType` (tag `form.type`, root of the filter forms) |
| — | `austral.filter.handler`, `austral.filter.doctrine_applier`, `austral.filter.view_builder` |

The services are private: use the public aliases `austral.filter.*`.

### Templates

The templates of admin-bundle (`Filter/filters.html.twig`, `Filter/view-elements.html.twig`) read
`filter.mapper.filters`, `oneFilter.formMapper.allFields` and `element.renderValue`: they become the view
contract (`views[group].form`, `.preserved`, `.active`, `.clear_url`), see the README.

The bundle has no template anymore: render the view with the filter theme of austral/design-bundle
(`@AustralDesign/filter/austral-filter.html.twig` or `<twig:Austral:Filter filter="{{ views.default }}"/>`).

### Protected helper methods are no longer static

These protected methods are now instance methods:

- `Filter::stringify()` and `chip()`

A subclass that overrides one of them must declare it without `static` (PHP refuses a static method that overrides a non-static one). A call through `self::` or `static::` from an instance method still works; prefer `$this->`.

```php
// Before
protected static function viewBox(string $path): string

// After
protected function viewBox(string $path): string
```
