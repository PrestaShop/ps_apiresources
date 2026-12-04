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

namespace PrestaShop\Module\APIResources\ApiPlatform\Resources\Category;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use PrestaShop\Module\APIResources\Validation\IframeValidationGroupsResolver;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DefaultLanguage;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\TypedRegex;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\AddCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\AddRootCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\DeleteCategoryCoverImageCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\DeleteCategoryThumbnailImageCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\EditCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\EditRootCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\SetCategoryIsEnabledCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotAddCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotDeleteImageException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotEditCategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CannotUpdateCategoryStatusException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Category\Query\GetCategoryForEditing;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSCreate;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSDelete;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSPartialUpdate;
use PrestaShopBundle\ApiPlatform\Metadata\LocalizedValue;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/categories/{categoryId}',
            CQRSQuery: GetCategoryForEditing::class,
            scopes: [
                'category_read',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
        ),
        new CQRSCreate(
            uriTemplate: '/categories',
            validationContext: [IframeValidationGroupsResolver::class, 'create'],
            CQRSCommand: AddCategoryCommand::class,
            CQRSQuery: GetCategoryForEditing::class,
            scopes: [
                'category_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::COMMAND_MAPPING,
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/categories/{categoryId}',
            validationContext: [IframeValidationGroupsResolver::class, 'update'],
            CQRSCommand: EditCategoryCommand::class,
            CQRSQuery: GetCategoryForEditing::class,
            scopes: [
                'category_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::COMMAND_MAPPING,
        ),
        new CQRSCreate(
            uriTemplate: '/categories/roots',
            validationContext: [IframeValidationGroupsResolver::class, 'create'],
            CQRSCommand: AddRootCategoryCommand::class,
            CQRSQuery: GetCategoryForEditing::class,
            scopes: [
                'category_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::ADD_ROOT_COMMAND_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Create a root category.',
                description: 'Creates a category directly under the absolute root category (the one holding the shop '
                    . 'root categories): no parent is taken from the payload, parentCategoryId is the absolute root '
                    . 'in the response. Without shopIds, the category is associated with the shops of the request context.',
            ),
            extraProperties: [
                // The shops of the context are used only when the payload has no shopIds (PrestaShop 9.2.0 and later,
                // the legacy add() associates the context shops on older versions)
                'defaultValues' => ['shopIds' => '[_context][shopIds]'],
            ],
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/categories/roots/{categoryId}',
            requirements: ['categoryId' => '\d+'],
            validationContext: [IframeValidationGroupsResolver::class, 'update'],
            CQRSCommand: EditRootCategoryCommand::class,
            CQRSQuery: GetCategoryForEditing::class,
            scopes: [
                'category_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: self::EDIT_ROOT_COMMAND_MAPPING,
            openapi: new OpenApiOperation(
                summary: 'Update a root category.',
                description: 'Updates the fields sent. The absolute root category itself cannot be edited and answers 422. '
                    . 'Any other category is accepted and edited where it stands: it is not moved under the absolute '
                    . 'root, and the core does not check that it is a root category. A localized field sent replaces '
                    . 'all its languages: a language left out takes the default language value in names and '
                    . 'linkRewrites and is emptied in the other fields, so send every language of a field.',
            ),
        ),
        new CQRSPartialUpdate(
            uriTemplate: '/categories/{categoryId}/status',
            CQRSCommand: SetCategoryIsEnabledCommand::class,
            CQRSQuery: GetCategoryForEditing::class,
            scopes: [
                'category_write',
            ],
            CQRSQueryMapping: self::QUERY_MAPPING,
            CQRSCommandMapping: [
                '[enabled]' => '[isEnabled]',
            ],
        ),
        new CQRSDelete(
            uriTemplate: '/categories/{categoryId}/cover',
            CQRSCommand: DeleteCategoryCoverImageCommand::class,
            scopes: [
                'category_write',
            ],
        ),
        new CQRSDelete(
            uriTemplate: '/categories/{categoryId}/thumbnail',
            CQRSCommand: DeleteCategoryThumbnailImageCommand::class,
            scopes: [
                'category_write',
            ],
        ),
    ],
    exceptionToStatus: [
        CategoryNotFoundException::class => Response::HTTP_NOT_FOUND,
        // The legacy add(), update() or image deletion failed: a shop-side failure, not the payload
        CannotAddCategoryException::class => Response::HTTP_INTERNAL_SERVER_ERROR,
        CannotEditCategoryException::class => Response::HTTP_INTERNAL_SERVER_ERROR,
        CannotUpdateCategoryStatusException::class => Response::HTTP_INTERNAL_SERVER_ERROR,
        CannotDeleteImageException::class => Response::HTTP_INTERNAL_SERVER_ERROR,
        // Base exception thrown directly by the handlers and by CategoryId (id 0); covers its constraint subclass
        CategoryException::class => Response::HTTP_UNPROCESSABLE_ENTITY,
    ],
)]
class Category
{
    #[ApiProperty(identifier: true)]
    public int $categoryId;

    public bool $enabled;

    #[LocalizedValue]
    #[DefaultLanguage(groups: ['Create'], fieldName: 'names')]
    #[DefaultLanguage(groups: ['Update'], fieldName: 'names', allowNull: true)]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_CATALOG_NAME,
        ]),
    ])]
    public array $names;

    #[LocalizedValue]
    #[DefaultLanguage(groups: ['Create'], fieldName: 'descriptions')]
    #[DefaultLanguage(groups: ['Update'], fieldName: 'descriptions', allowNull: true)]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::CLEAN_HTML_NO_IFRAME,
            'groups' => ['NoIframe'],
        ]),
        new TypedRegex([
            'type' => TypedRegex::CLEAN_HTML_ALLOW_IFRAME,
            'groups' => ['AllowIframe'],
        ]),
    ])]
    public array $descriptions;

    #[LocalizedValue]
    #[DefaultLanguage(groups: ['Create'], fieldName: 'additionalDescriptions')]
    #[DefaultLanguage(groups: ['Update'], fieldName: 'additionalDescriptions', allowNull: true)]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::CLEAN_HTML_NO_IFRAME,
            'groups' => ['NoIframe'],
        ]),
        new TypedRegex([
            'type' => TypedRegex::CLEAN_HTML_NO_IFRAME,
            'groups' => ['AllowIframe'],
        ]),
    ])]
    public array $additionalDescriptions;

    #[LocalizedValue]
    #[DefaultLanguage(groups: ['Create'], fieldName: 'linkRewrites')]
    #[DefaultLanguage(groups: ['Update'], fieldName: 'linkRewrites', allowNull: false)]
    #[Assert\All(constraints: [
        new TypedRegex([
            'type' => TypedRegex::TYPE_URL,
        ]),
    ])]
    public array $linkRewrites;

    #[LocalizedValue]
    #[DefaultLanguage(groups: ['Create'], fieldName: 'metaTitles')]
    #[DefaultLanguage(groups: ['Update'], fieldName: 'metaTitles', allowNull: true)]
    public array $metaTitles;

    #[LocalizedValue]
    #[DefaultLanguage(groups: ['Create'], fieldName: 'metaDescriptions')]
    #[DefaultLanguage(groups: ['Update'], fieldName: 'metaDescriptions', allowNull: true)]
    public array $metaDescriptions;

    public int $position;

    public int $parentCategoryId;

    public string $redirectType;

    public ?int $redirectTarget = null;

    /**
     * @var int[]
     */
    #[ApiProperty(openapiContext: ['example' => [1, 3]])]
    #[Assert\NotBlank(allowNull: true)]
    public array $shopIds;

    public const QUERY_MAPPING = [
        '[id]' => '[categoryId]',
        '[active]' => '[enabled]',
        '[name]' => '[names]',
        '[description]' => '[descriptions]',
        '[additionalDescription]' => '[additionalDescriptions]',
        '[shopAssociationIds]' => '[shopIds]',
        '[metaTitle]' => '[metaTitles]',
        '[metaDescription]' => '[metaDescriptions]',
        '[linkRewrite]' => '[linkRewrites]',
        '[parentId]' => '[parentCategoryId]',
    ];

    public const COMMAND_MAPPING = [
        '[names]' => '[localizedNames]',
        '[enabled]' => '[isEnabled]',
        '[descriptions]' => '[localizedDescriptions]',
        '[additionalDescriptions]' => '[localizedAdditionalDescriptions]',
        '[shopIds]' => '[associatedShopIds]',
        '[metaTitles]' => '[localizedMetaTitles]',
        '[metaDescriptions]' => '[localizedMetaDescriptions]',
        '[linkRewrites]' => '[localizedLinkRewrites]',
    ];

    /**
     * AddRootCategoryCommand takes the localized names and link rewrites as constructor
     * arguments named "name" and "linkRewrite" (no parent category, unlike AddCategoryCommand).
     * The status maps to "isActive" (the command constructor argument / setter), not "isEnabled".
     */
    public const ADD_ROOT_COMMAND_MAPPING = [
        '[names]' => '[name]',
        '[linkRewrites]' => '[linkRewrite]',
        '[enabled]' => '[isActive]',
        '[descriptions]' => '[localizedDescriptions]',
        '[additionalDescriptions]' => '[localizedAdditionalDescriptions]',
        '[shopIds]' => '[associatedShopIds]',
        '[metaTitles]' => '[localizedMetaTitles]',
        '[metaDescriptions]' => '[localizedMetaDescriptions]',
    ];

    public const EDIT_ROOT_COMMAND_MAPPING = [
        '[names]' => '[localizedNames]',
        '[linkRewrites]' => '[localizedLinkRewrites]',
        '[enabled]' => '[isActive]',
        '[descriptions]' => '[localizedDescriptions]',
        '[additionalDescriptions]' => '[localizedAdditionalDescriptions]',
        '[shopIds]' => '[associatedShopIds]',
        '[metaTitles]' => '[localizedMetaTitles]',
        '[metaDescriptions]' => '[localizedMetaDescriptions]',
    ];
}
