<?php

/*
 * This file is part of the Austral Filter Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\FilterBundle\Tests\Filter;

use Austral\FilterBundle\Criteria\Criterion;
use Austral\FilterBundle\Criteria\Operator;
use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\DateFilter;
use Austral\FilterBundle\Filter\EntityFilter;
use Austral\FilterBundle\Filter\RangeFilter;
use Austral\FilterBundle\Filter\TextFilter;
use Austral\FilterBundle\Tests\Fixtures\Entity\Category;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Field\EntityField;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

final class FiltersTest extends TestCase
{
  public function testTheBase(): void
  {
    $filter = new TextFilter('title');

    self::assertSame('title', $filter->getName());
    self::assertSame('title', $filter->getPropertyPath());
    self::assertSame('fields.title.entitled', $filter->getOption('label'));
    self::assertSame(['title'], $filter->getFieldNames());
    self::assertTrue($filter->isVisible());
    self::assertSame('category.name', new TextFilter('category', ['property_path' => 'category.name'])->getPropertyPath());
  }

  public function testTheNameIsAParameterName(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('use the "property_path" option for a path');
    new TextFilter('category.name');
  }

  public function testAnUnknownOption(): void
  {
    $this->expectException(UndefinedOptionsException::class);
    new TextFilter('title', ['formField' => []]);
  }

  public function testGetAnUnknownOption(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    new TextFilter('title')->getOption('query');
  }

  public function testTheFieldOptions(): void
  {
    $mapper = new FormMapper('default');
    new TextFilter('title', ['label' => 'labels.title', 'field_options' => ['placeholder' => 'search', 'required' => true]])->buildForm($mapper);

    $field = $mapper->getField('title');
    self::assertInstanceOf(TextField::class, $field);
    self::assertSame('labels.title', $field->getLabel());
    self::assertTrue($field->isRequired());
    self::assertSame('search', $field->getOption('placeholder'));
  }

  public function testText(): void
  {
    $filter = new TextFilter('title');

    self::assertSame('a b', $filter->normalize(['title' => '  a b ']));
    self::assertSame('0', $filter->normalize(['title' => '0']));
    self::assertNull($filter->normalize(['title' => '   ']));
    self::assertNull($filter->normalize(['title' => null]));
    self::assertNull($filter->normalize([]));
    self::assertEquals([new Criterion('title', Operator::LIKE, '%100!%%', true)], $filter->criteria('100%'));
    self::assertEquals([new Criterion('title', Operator::LIKE, 'a%', false)], new TextFilter('title', ['operator' => TextFilter::STARTS_WITH, 'case_sensitive' => true])->criteria('a'));
    self::assertEquals([new Criterion('title', Operator::LIKE, '%a', true)], new TextFilter('title', ['operator' => TextFilter::ENDS_WITH])->criteria('a'));
    self::assertEquals([new Criterion('keyname', Operator::EQUAL, 'a_b', true)], new TextFilter('keyname', ['operator' => TextFilter::EQUAL])->criteria('a_b'));
    self::assertSame([['fields' => ['title'], 'label' => 'fields.title.entitled', 'label_parameters' => [], 'value' => 'a', 'translate_value' => false]], $filter->display('a'));
  }

  public function testAnUnknownTextOperator(): void
  {
    $this->expectException(InvalidOptionsException::class);
    new TextFilter('title', ['operator' => 'LIKE']);
  }

  public function testChoice(): void
  {
    $filter = new ChoiceFilter('level', ['choices' => ['choices.low' => 0, 'choices.high' => 1, 'Group' => ['choices.other' => 'other']]]);

    self::assertSame(0, $filter->normalize(['level' => 0]));
    self::assertSame('0', $filter->normalize(['level' => '0']));
    self::assertNull($filter->normalize(['level' => '']));
    self::assertNull($filter->normalize(['level' => null]));
    self::assertEquals([new Criterion('level', Operator::EQUAL, 0)], $filter->criteria(0));
    self::assertSame('choices.low', $filter->display(0)[0]['value']);
    self::assertSame('choices.low', $filter->display('0')[0]['value']);
    self::assertSame('choices.other', $filter->display('other')[0]['value']);
    self::assertSame('unknown', $filter->display('unknown')[0]['value']);
    self::assertTrue($filter->display(0)[0]['translate_value']);

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    $field = $mapper->getField('level');
    self::assertInstanceOf(SelectField::class, $field);
    self::assertSame('filter.all', $field->getSymfonyOptions()['placeholder']);
    self::assertFalse($field->getSymfonyOptions()['multiple']);
    self::assertArrayNotHasKey('choice_translation_domain', $field->getSymfonyOptions(), 'The labels are translation keys by default.');
  }

  public function testChoicesShownAsTheyAre(): void
  {
    // Values of the data (levels of log...): neither the options nor the chip are translated
    $filter = new ChoiceFilter('level', ['choices' => ['ERROR' => 400, 'CRITICAL' => 500], 'translate_choices' => false]);

    self::assertSame('ERROR', $filter->display(400)[0]['value']);
    self::assertFalse($filter->display(400)[0]['translate_value']);

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    $field = $mapper->getField('level');
    self::assertInstanceOf(SelectField::class, $field);
    $options = $field->getSymfonyOptions();
    self::assertFalse($options['choice_translation_domain']);
    self::assertSame('filter.all', $options['placeholder'], 'The placeholder stays.');
  }

  public function testMultipleChoices(): void
  {
    $filter = new ChoiceFilter('status', ['choices' => ['Draft' => 'draft', 'Published' => 'published'], 'multiple' => true, 'widget' => ChoiceFilter::WIDGET_CHOICE]);

    self::assertSame(['draft'], $filter->normalize(['status' => ['', 'draft']]));
    self::assertNull($filter->normalize(['status' => []]));
    self::assertEquals([new Criterion('status', Operator::IN, ['draft', 'published'])], $filter->criteria(['draft', 'published']));
    self::assertSame(['Draft', 'Published'], $filter->display(['draft', 'published'])[0]['value']);

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertInstanceOf(ChoiceField::class, $mapper->getField('status'));
    self::assertFalse($mapper->getField('status')->getSymfonyOptions()['placeholder']);
  }

  public function testAChoiceEnumIsComparedByItsValue(): void
  {
    $filter = new ChoiceFilter('status', ['choices' => []]);

    self::assertEquals([new Criterion('status', Operator::EQUAL, 'b')], $filter->criteria(BackedEnumFixture::B));
  }

  public function testChoicesAreRequired(): void
  {
    $this->expectException(MissingOptionsException::class);
    new ChoiceFilter('status');
  }

  public function testTheFormatOption(): void
  {
    $filter = new ChoiceFilter('status', ['choices' => ['Draft' => 'draft'], 'format' => static fn (string $value): string => strtoupper($value)]);

    self::assertSame([['fields' => ['status'], 'label' => 'fields.status.entitled', 'label_parameters' => [], 'value' => 'DRAFT', 'translate_value' => false]], $filter->display('draft'));
  }

  public function testBoolean(): void
  {
    $filter = new BooleanFilter('enabled');

    self::assertTrue($filter->normalize(['enabled' => '1']));
    self::assertFalse($filter->normalize(['enabled' => '0']));
    self::assertNull($filter->normalize(['enabled' => BooleanFilter::EMPTY]));
    self::assertNull($filter->normalize(['enabled' => null]));
    self::assertSame(['filter.boolean.yes' => '1', 'filter.boolean.no' => '0'], $filter->getChoices());
    self::assertEquals([new Criterion('enabled', Operator::EQUAL, false)], $filter->criteria(false));
    self::assertEquals([new Criterion('enabled', Operator::EQUAL, true)], $filter->criteria(true));
    self::assertSame('filter.boolean.no', $filter->display(false)[0]['value']);
    self::assertTrue($filter->display(false)[0]['translate_value']);
  }

  public function testBooleanWithEmpty(): void
  {
    $filter = new BooleanFilter('featured', ['empty' => true, 'empty_label' => 'labels.unknown']);

    self::assertSame(BooleanFilter::EMPTY, $filter->normalize(['featured' => 'empty']));
    self::assertSame(['filter.boolean.yes' => '1', 'filter.boolean.no' => '0', 'labels.unknown' => 'empty'], $filter->getChoices());
    self::assertEquals([new Criterion('featured', Operator::IS_NULL)], $filter->criteria(BooleanFilter::EMPTY));
    self::assertSame('labels.unknown', $filter->display(BooleanFilter::EMPTY)[0]['value']);
  }

  public function testDate(): void
  {
    $filter = new DateFilter('createdAt', ['display_format' => 'd/m/Y']);
    $day = $filter->normalize(['createdAt' => new \DateTime('2026-11-25 14:30:00')]);

    self::assertEquals(new \DateTimeImmutable('2026-11-25 00:00:00'), $day);
    self::assertNull($filter->normalize(['createdAt' => '2026-11-25']));
    self::assertEquals([
      new Criterion('createdAt', Operator::GREATER_OR_EQUAL, new \DateTimeImmutable('2026-11-25')),
      new Criterion('createdAt', Operator::LESS, new \DateTimeImmutable('2026-11-26')),
    ], $filter->criteria($day));
    self::assertSame('25/11/2026', $filter->display($day)[0]['value']);

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertInstanceOf(DateField::class, $mapper->getField('createdAt'));
  }

  public function testDateRange(): void
  {
    $filter = new RangeFilter('created', ['property_path' => 'createdAt']);
    $value = $filter->normalize(['created_from' => new \DateTime('2026-11-01 10:00'), 'created_to' => new \DateTimeImmutable('2026-11-30 10:00')]);

    self::assertSame(['created_from', 'created_to'], $filter->getFieldNames());
    self::assertEquals(['from' => new \DateTimeImmutable('2026-11-01'), 'to' => new \DateTimeImmutable('2026-11-30')], $value);
    self::assertEquals([
      new Criterion('createdAt', Operator::GREATER_OR_EQUAL, new \DateTimeImmutable('2026-11-01')),
      new Criterion('createdAt', Operator::LESS, new \DateTimeImmutable('2026-12-01')),
    ], $filter->criteria($value));
    self::assertSame([
      ['fields' => ['created_from'], 'label' => 'fields.created.from.entitled', 'label_parameters' => [], 'value' => '01/11/2026', 'translate_value' => false],
      ['fields' => ['created_to'], 'label' => 'fields.created.to.entitled', 'label_parameters' => [], 'value' => '30/11/2026', 'translate_value' => false],
    ], $filter->display($value));
    self::assertNull($filter->normalize(['created_from' => null]));
    self::assertNull($filter->normalize(['created_from' => 5]));

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertInstanceOf(DateField::class, $mapper->getField('created_from'));
    self::assertInstanceOf(DateField::class, $mapper->getField('created_to'));
    $group = $mapper->findNode('default-group-created') ?? self::findGroup($mapper);
    self::assertInstanceOf(Group::class, $group);
    self::assertSame(['created_from', 'created_to'], $group->getFieldNames());
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function dateFormats(): iterable
  {
    yield 'default format of the field' => [[], '25/11/2026'];
    yield 'other field options' => [['field_options' => ['required' => true]], '25/11/2026'];
    yield 'dd/MM/yyyy' => [['field_options' => ['date_format' => 'dd/MM/yyyy']], '25/11/2026'];
    yield 'yyyy-MM-dd' => [['field_options' => ['date_format' => 'yyyy-MM-dd']], '2026-11-25'];
    yield 'explicit display_format' => [['display_format' => 'd.m.y'], '25.11.26'];
    yield 'explicit display_format and format of the field' => [['display_format' => 'd.m.y', 'field_options' => ['date_format' => 'yyyy-MM-dd']], '25.11.26'];
    yield 'format first' => [['display_format' => 'd.m.y', 'format' => static fn (\DateTimeInterface $date): string => $date->format('Y')], '2026'];
  }

  /**
   * @param array<string, mixed> $options
   */
  #[DataProvider('dateFormats')]
  public function testTheDateFormat(array $options, string $expected): void
  {
    $day = new \DateTimeImmutable('2026-11-25');

    self::assertSame([$expected], array_column(new DateFilter('createdAt', $options)->display($day), 'value'));
    self::assertSame([$expected, $expected], array_column(new RangeFilter('created', $options)->display(['from' => $day, 'to' => $day]), 'value'));
  }

  public function testNumberRange(): void
  {
    $filter = new RangeFilter('price', ['type' => RangeFilter::TYPE_NUMBER]);
    $value = $filter->normalize(['price_from' => 0, 'price_to' => null]);

    self::assertSame(['from' => 0, 'to' => null], $value);
    self::assertEquals([new Criterion('price', Operator::GREATER_OR_EQUAL, 0)], $filter->criteria($value));
    self::assertEquals([new Criterion('price', Operator::LESS_OR_EQUAL, 9.5)], $filter->criteria(['from' => null, 'to' => 9.5]));
    self::assertSame(['0'], array_column($filter->display($value), 'value'));
    self::assertNull($filter->normalize(['price_from' => '10']));

    $mapper = new FormMapper('default');
    $filter->buildForm($mapper);
    self::assertInstanceOf(NumberField::class, $mapper->getField('price_to'));
  }

  public function testEntity(): void
  {
    $news = new Category('News');
    $sport = new Category('Sport');
    $filter = new EntityFilter('category', ['class' => Category::class]);

    self::assertSame($news, $filter->normalize(['category' => $news]));
    self::assertSame([$news, $sport], $filter->normalize(['category' => new \ArrayIterator([$news, $sport])]));
    self::assertNull($filter->normalize(['category' => []]));
    self::assertNull($filter->normalize(['category' => 'News']));
    self::assertEquals([new Criterion('category', Operator::EQUAL, $news)], $filter->criteria($news));
    self::assertEquals([new Criterion('category', Operator::IN, [$news, $sport])], $filter->criteria([$news, $sport]));
    self::assertSame('News', $filter->display($news)[0]['value']);
    self::assertSame(['News', 'Sport'], $filter->display([$news, $sport])[0]['value']);

    $mapper = new FormMapper('default');
    new EntityFilter('category', ['class' => Category::class, 'choice_label' => 'name'])->buildForm($mapper);
    $field = $mapper->getField('category');
    self::assertInstanceOf(EntityField::class, $field);
    self::assertSame(Category::class, $field->getSymfonyOptions()['class']);
    self::assertSame('name', $field->getSymfonyOptions()['choice_label']);
    self::assertSame('filter.all', $field->getSymfonyOptions()['placeholder']);
    self::assertFalse($field->isCreateEnabled(), 'A filter does not create the entity.');
    self::assertFalse($field->isEditEnabled(), 'A filter does not edit the entity.');
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function entityLabels(): iterable
  {
    yield 'no choice_label' => [[], 'text 7'];
    yield 'property' => [['choice_label' => 'title'], 'title 7'];
    yield 'nested path' => [['choice_label' => 'parent.title'], 'title 1'];
    yield 'property named as the PHP function "key"' => [['choice_label' => 'key'], 'key 7'];
    yield 'property named as the PHP function "date"' => [['choice_label' => 'date'], 'date 7'];
    yield 'closure' => [['choice_label' => static fn (EntityFixture $entity): string => strtoupper($entity->title)], 'TITLE 7'];
    yield 'array callable' => [['choice_label' => [EntityFixture::class, 'label']], 'label 7'];
    yield 'integer label' => [['choice_label' => 'id'], '7'];
    yield 'stringable label' => [['choice_label' => 'parent'], 'text 1'];
    yield 'empty label' => [['choice_label' => static fn (): string => ''], ''];
    yield 'null label' => [['choice_label' => static fn (): ?string => null], 'text 7'];
    yield 'array label' => [['choice_label' => static fn (): array => ['a']], 'text 7'];
    yield 'object label' => [['choice_label' => static fn (): object => new \stdClass()], 'text 7'];
    yield 'format first' => [['choice_label' => 'title', 'format' => static fn (EntityFixture $entity): string => "format {$entity->id}"], 'format 7'];
  }

  /**
   * @param array<string, mixed> $options
   */
  #[DataProvider('entityLabels')]
  public function testTheEntityLabel(array $options, string $expected): void
  {
    $filter = new EntityFilter('category', ['class' => EntityFixture::class] + $options);

    self::assertSame([['fields' => ['category'], 'label' => 'fields.category.entitled', 'label_parameters' => [], 'value' => $expected, 'translate_value' => false]], $filter->display(new EntityFixture(7, new EntityFixture(1))));
  }

  public function testTheLabelsOfSeveralEntities(): void
  {
    $entities = [new EntityFixture(7), new EntityFixture(8)];
    $value = static fn (array $options): string|array => new EntityFilter('category', ['class' => EntityFixture::class, 'multiple' => true] + $options)->display($entities)[0]['value'];

    self::assertSame(['title 7', 'title 8'], $value(['choice_label' => 'title']));
    self::assertSame(['text 7', 'text 8'], $value([]));
    self::assertSame(['text 7', 'ok'], $value(['choice_label' => static fn (EntityFixture $entity): ?string => 8 === $entity->id ? 'ok' : null]), 'Each label has its own fallback.');
    self::assertSame('2 entities', $value(['choice_label' => 'title', 'format' => static fn (array $entities): string => \count($entities).' entities']));
  }

  public function testTheArgumentsOfACallableChoiceLabel(): void
  {
    $calls = [];
    $label = static function (object $entity, mixed $key, mixed $value) use (&$calls): string {
      $calls[] = [$entity, $key, $value];

      return 'label';
    };
    $filter = new EntityFilter('category', ['class' => EntityFixture::class, 'choice_label' => $label]);
    $first = new EntityFixture(7);
    $second = new EntityFixture(8);
    $withoutId = new \stdClass();

    $filter->display($first);
    $filter->display([$first, $second, $withoutId]);

    self::assertSame([[$first, 0, '7'], [$first, 0, '7'], [$second, 1, '8'], [$withoutId, 2, '2']], $calls);
  }

  public function testTheEntityFieldNeverAllowsCreateOrEdit(): void
  {
    // A filter never shows the create or edit button: field_options cannot enable them
    $mapper = new FormMapper('default');
    new EntityFilter('category', ['class' => Category::class, 'field_options' => ['allow' => ['create' => true, 'edit' => true]]])->buildForm($mapper);

    $field = $mapper->getField('category');
    self::assertInstanceOf(EntityField::class, $field);
    self::assertFalse($field->isCreateEnabled());
    self::assertFalse($field->isEditEnabled());
  }

  private static function findGroup(FormMapper $mapper): ?Group
  {
    foreach ($mapper->getNodes() as $node)
    {
      foreach ($node->getChildNodes() as $child)
      {
        if ($child instanceof Group)
        {
          return $child;
        }
      }
    }

    return null;
  }
}

enum BackedEnumFixture: string
{
  case A = 'a';
  case B = 'b';
}

final class EntityFixture implements \Stringable
{
  public string $title;

  public string $key;

  public string $date;

  public function __construct(public int $id, public ?self $parent = null)
  {
    $this->title = "title {$id}";
    $this->key = "key {$id}";
    $this->date = "date {$id}";
  }

  public static function label(self $entity): string
  {
    return "label {$entity->id}";
  }

  public function __toString(): string
  {
    return "text {$this->id}";
  }
}
