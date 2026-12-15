<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Frontend;

use Shopware\Core\Framework\Adapter\Twig\TemplateFinderInterface;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/** Renders @FamilyGamesPlugin/familygames/* templates (autoescaped Twig) without any Storefront dependency. */
class FrontendRenderer
{
    public const TEMPLATE_PREFIX = '@FamilyGamesPlugin/familygames/';

    public function __construct(
        protected readonly TemplateFinderInterface $templateFinder,
        protected readonly Environment $twig,
    ) {}

    /** @param array<string, mixed> $parameters */
    public function render(string $template, array $parameters = [], int $status = Response::HTTP_OK): Response
    {
        $name = $this->templateFinder->find(self::TEMPLATE_PREFIX . $template . '.html.twig');
        $response = new Response($this->twig->render($name, $parameters), $status);
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
