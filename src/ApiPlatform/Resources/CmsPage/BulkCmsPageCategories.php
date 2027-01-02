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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\CmsPage;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\BulkDeleteCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\BulkDisableCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\BulkEnableCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryNotFoundException;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSDelete(
            uriTemplate: '/cms-pages/categories/bulk-delete',
            CQRSCommand: BulkDeleteCmsPageCategoryCommand::class,
            scopes: [
                'cms_page_category_write',
            ],
            allowEmptyBody: false,
            openapi: new OpenApiOperation(
                summary: 'Delete several CMS page categories.',
                description: 'Deletes the listed categories. Each category is deleted with all its subcategories and '
                    . 'all their pages. The handler stops at the first unknown category with a 404: the categories '
                    . 'listed before it are already deleted, the following ones are not. A category listed after one '
                    . 'of its ancestors is already gone when its turn comes: the request answers 404 although every '
                    . 'listed category is deleted. The root category cannot be deleted: it answers 422, the categories '
                    . 'listed before it are already deleted.',
            ),
        ),
        // Deliberate deviation from ADR 0023 (one PATCH bulk-update-status with the value in the body): the core only
        // has BulkEnableCmsPageCategoryCommand and BulkDisableCmsPageCategoryCommand, one command per status, and the
        // module cannot pick a command from a body value. A core command taking the status would bring the ADR
        // endpoint.
        new CQRSPartialUpdate(
            uriTemplate: '/cms-pages/categories/bulk-enable',
            output: false,
            CQRSCommand: BulkEnableCmsPageCategoryCommand::class,
            scopes: [
                'cms_page_category_write',
            ],
            openapi: new OpenApiOperation(
                summary: 'Enable several CMS page categories.',
                description: 'Enables the listed categories. The handler stops at the first unknown category with a '
                    . '404: the categories listed before it are already enabled, the following ones are not.',
            ),
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/cms-pages/categories/bulk-disable',
            output: false,
            CQRSCommand: BulkDisableCmsPageCategoryCommand::class,
            scopes: [
                'cms_page_category_write',
            ],
            openapi: new OpenApiOperation(
                summary: 'Disable several CMS page categories.',
                description: 'Disables the listed categories. The handler stops at the first unknown category with a '
                    . '404: the categories listed before it are already disabled, the following ones are not.',
            ),
        ),
    ],
    exceptionToStatus: [
        CmsPageCategoryNotFoundException::class => Response::HTTP_NOT_FOUND,
        // The constraint and Cannot* exceptions extend the base exception, not the not-found one
        CmsPageCategoryException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class BulkCmsPageCategories
{
    /**
     * @var int[]
     */
    #[ApiProperty(openapiContext: ['example' => [1, 3]])]
    #[Assert\NotBlank]
    #[Assert\Unique]
    #[Assert\All([new Assert\Sequentially([new Assert\Type('integer'), new Assert\Positive()])])]
    public array $cmsPageCategoryIds;
}
