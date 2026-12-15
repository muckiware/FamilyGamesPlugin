<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Framework\Routing;

use Shopware\Core\Framework\Routing\AbstractRouteScope;
use Symfony\Component\HttpFoundation\Request;

/**
 * Route scope of the login-free frontend. Deliberately not ApiContextRouteScopeDependant: no API
 * authentication or API context is involved, and the scope is only allowed below /familygames.
 */
class FamilyGamesRouteScope extends AbstractRouteScope
{
    final public const ID = 'familygames';
    final public const ALLOWED_PATH = 'familygames';

    public function __construct()
    {
        $this->allowedPaths = [self::ALLOWED_PATH];
    }

    public function isAllowed(Request $request): bool
    {
        return true;
    }

    public function getId(): string
    {
        return self::ID;
    }
}
