<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

declare(strict_types=1);

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Category\Dto;

use PrestaShop\PrestaShop\Core\Domain\Category\ValueObject\RedirectType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Redirection of a category, the parameters of the RedirectOption its commands take: the type and the
 * target are set together.
 */
class CategoryRedirectOption
{
    #[Assert\NotNull]
    #[Assert\Choice(choices: RedirectType::AVAILABLE_REDIRECT_TYPES)]
    public string $redirectType;

    /**
     * Id of the target category, 0 for none (ignored by the 404 type, must be 0 with the 410 type).
     */
    #[Assert\PositiveOrZero]
    public int $redirectTargetId = 0;
}
