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

namespace Austral\FilterBundle\Tests\Theme;

use Austral\FilterBundle\Filter\BooleanFilter;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\RangeFilter;
use Austral\FilterBundle\Filter\TextFilter;
use Austral\FilterBundle\Form\FilterFormFactory;
use Austral\FilterBundle\Handler\FilterHandler;
use Austral\FilterBundle\Mapper\FilterMapper;
use Austral\FilterBundle\Tests\Fixtures\FormFactory;
use Austral\FilterBundle\View\FilterViewBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\AppVariable;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The minimal theme rendered with Twig and the form theme of Symfony.
 */
final class ThemeTest extends TestCase
{
  public function testTheForm(): void
  {
    $xpath = $this->render('/admin/pages?sort=name&page=2&filters[default][name]=hello&filters[homepage][name]=home');

    $form = '//div[@id="pages-filter-default"]/form';
    self::assertSame('get', strtolower($this->attribute($xpath, $form, 'method')));
    self::assertSame('/admin/pages', $this->attribute($xpath, $form, 'action'));
    self::assertSame('austral-filter-form', $this->attribute($xpath, $form, 'class'));
    self::assertSame('filters.title', $xpath->evaluate('string('.$form.'/h2)'));
    self::assertSame('name', $this->attribute($xpath, $form.'/input[@type="hidden"][@name="sort"]', 'value'));
    self::assertSame('home', $this->attribute($xpath, $form.'/input[@type="hidden"][@name="filters[homepage][name]"]', 'value'));
    self::assertSame(0, $xpath->query($form.'//input[@name="page"]')->length);
    self::assertSame('hello', $this->attribute($xpath, $form.'//input[@type="text"][@name="filters[default][name]"]', 'value'));
    self::assertSame(1, $xpath->query($form.'//select[@name="filters[default][enabled]"]')->length);
    self::assertSame(1, $xpath->query($form.'//input[@name="filters[default][created_from]"]')->length);
    self::assertSame(1, $xpath->query($form.'//input[@name="filters[default][created_to]"]')->length);
    self::assertSame(0, $xpath->query($form.'//input[contains(@name, "_token")]')->length);
    self::assertSame('filter.search', $xpath->evaluate('string('.$form.'//button[@type="submit"])'));
    self::assertSame('/admin/pages?'.http_build_query(['sort' => 'name', 'filters' => ['homepage' => ['name' => 'home']]]), $this->attribute($xpath, $form.'//a[@class="austral-filter-clear"]', 'href'));
  }

  public function testTheActiveValues(): void
  {
    $xpath = $this->render('/admin/pages?filters[default][name]=hello&filters[default][enabled]=1&filters[default][status][]=draft&filters[default][status][]=published');

    $items = '//div[@id="pages-filter-default"]/ul[@class="austral-filter-active"]/li';
    self::assertSame(3, $xpath->query($items)->length);
    self::assertSame('fields.name.entitled', $xpath->evaluate('string('.$items.'[1]/span[@class="austral-filter-active-label"])'));
    self::assertSame('hello', $xpath->evaluate('string('.$items.'[1]/span[@class="austral-filter-active-value"])'));
    self::assertStringStartsWith('/admin/pages?', $this->attribute($xpath, $items.'[1]/a', 'href'));
    self::assertSame('filter.boolean.yes', $xpath->evaluate('string('.$items.'[2]/span[@class="austral-filter-active-value"])'));
    self::assertSame('Draft, Published', $xpath->evaluate('string('.$items.'[3]/span[@class="austral-filter-active-value"])'));
    self::assertSame('austral-filter-active-item austral-filter-active-item--status', $this->attribute($xpath, $items.'[3]', 'class'));
    self::assertSame(0, $xpath->query('//div[@id="pages-filter-homepage"]/ul')->length);
    self::assertSame(0, $xpath->query('//div[@id="pages-filter-homepage"]//a[@class="austral-filter-clear"]')->length);
  }

  public function testTheValuesAreEscaped(): void
  {
    $value = '"><script>alert(1)</script>';
    $html = $this->html('/admin/pages?'.http_build_query(['sort' => $value, 'filters' => ['default' => ['name' => $value]]]));
    $xpath = $this->xpath($html);

    self::assertStringNotContainsString('<script>', $html);
    self::assertSame(0, $xpath->query('//script')->length);
    self::assertSame($value, $this->attribute($xpath, '//input[@type="hidden"][@name="sort"]', 'value'));
    self::assertSame($value, $xpath->evaluate('string(//span[@class="austral-filter-active-value"])'));
  }

  public function testATheme(): void
  {
    $xpath = $this->xpath($this->html('/admin/pages?filters[default][name]=hello', "{% extends '@AustralFilter/filter/austral-filter.html.twig' %}{% block austral_filter_active_item %}<li class=\"custom\">{{ active.value }}</li>{% endblock %}"));

    self::assertSame('hello', $xpath->evaluate('string(//li[@class="custom"])'));
  }

  private function render(string $uri): \DOMXPath
  {
    return $this->xpath($this->html($uri));
  }

  private function html(string $uri, ?string $theme = null): string
  {
    $mapper = new FilterMapper('pages');
    $mapper->filter()
      ->add(new TextFilter('name'))
      ->add(new BooleanFilter('enabled'))
      ->add(new RangeFilter('created'))
      ->add(new ChoiceFilter('status', ['choices' => ['Draft' => 'draft', 'Published' => 'published'], 'multiple' => true]));
    $mapper->filter('homepage')->add(new TextFilter('name'));
    $request = Request::create($uri);
    $state = new FilterHandler(new FilterFormFactory(FormFactory::create()), new EventDispatcher())->handle($mapper, $request);
    $views = new FilterViewBuilder()->build($state, $request);

    $bridge = \dirname((string) new \ReflectionClass(AppVariable::class)->getFileName());
    $filesystem = new FilesystemLoader([$bridge.'/Resources/views/Form']);
    $filesystem->addPath(__DIR__.'/../../src/Resources/views', 'AustralFilter');
    $twig = new Environment(new ChainLoader([new ArrayLoader(['theme.html.twig' => $theme ?? '']), $filesystem]), ['strict_variables' => true]);
    $twig->addExtension(new FormExtension());
    $twig->addExtension(new TranslationExtension());
    $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
    $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));

    $template = null !== $theme ? 'theme.html.twig' : '@AustralFilter/filter/austral-filter.html.twig';
    $html = '';
    foreach ($views as $view)
    {
      $html .= $twig->render($template, ['filter' => $view]);
    }

    return $html;
  }

  private function xpath(string $html): \DOMXPath
  {
    $document = new \DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new \DOMXPath($document);
  }

  private function attribute(\DOMXPath $xpath, string $query, string $name): string
  {
    $element = $xpath->query($query)->item(0);
    self::assertInstanceOf(\DOMElement::class, $element, "No element for {$query}");

    return $element->getAttribute($name);
  }
}
