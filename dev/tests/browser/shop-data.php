<?php

/**
 * The category and products of the browser tests: three simple products and a configurable one with two colors.
 * Run it in the root of a shop that is only for tests: php dev/tests/browser/shop-data.php
 */

declare(strict_types=1);

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterfaceFactory;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductAttributeManagementInterface;
use Magento\Catalog\Api\ProductAttributeOptionManagementInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\ConfigurableProduct\Helper\Product\Options\Factory as ConfigurableOptions;
use Magento\Eav\Api\Data\AttributeOptionInterfaceFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Indexer\Model\Indexer\CollectionFactory as IndexerCollectionFactory;

require getcwd() . '/app/bootstrap.php';

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$products = $om->get(ProductRepositoryInterface::class);
try {
    $products->get('wool-sweater');
    echo "The products are already there\n";
    exit(0);
} catch (NoSuchEntityException) {
    echo "Creating the products\n";
}

$attributes = $om->get(ProductAttributeRepositoryInterface::class);
$options = $om->get(ProductAttributeOptionManagementInterface::class);
$color = $attributes->get('color');
$group = $om->create(\Magento\Catalog\Model\Product::class)->getDefaultAttributeSetId();
$set = $om->get(\Magento\Eav\Api\AttributeSetRepositoryInterface::class)->get($group);
$om->get(ProductAttributeManagementInterface::class)
    ->assign($set->getAttributeSetId(), $set->getDefaultGroupId(), 'color', 100);
$colors = [];
foreach (['Red', 'Blue'] as $label) {
    $colors[$label] = (int)$options->add(
        'color',
        $om->get(AttributeOptionInterfaceFactory::class)->create()->setLabel($label)
    );
}

$category = $om->get(CategoryInterfaceFactory::class)->create();
$category->setName('Clothes')->setParentId(2)->setIsActive(true)->setIncludeInMenu(true)->setIsAnchor(true);
$category = $om->get(CategoryRepositoryInterface::class)->save($category);

$create = function (
    string $sku,
    string $name,
    float $price,
    string $color,
    int $visibility = Visibility::VISIBILITY_BOTH
) use (
    $om,
    $products,
    $category,
    $colors,
    $set
): ProductInterface {
    $product = $om->get(ProductInterfaceFactory::class)->create();
    $product->setTypeId('simple')->setAttributeSetId($set->getAttributeSetId())->setSku($sku)->setName($name)
        ->setPrice($price)->setWeight(1)->setStatus(Status::STATUS_ENABLED)->setVisibility($visibility)
        ->setWebsiteIds([1])->setCategoryIds([$category->getId()])->setColor($colors[$color])
        ->setStockData(['qty' => 100, 'is_in_stock' => 1]);
    return $products->save($product);
};
$create('cotton-shirt', 'Cotton Shirt', 30, 'Red');
$create('linen-shirt', 'Linen Shirt', 45, 'Blue');
$create('silk-scarf', 'Silk Scarf', 20, 'Red');

$variants = [];
$values = [];
foreach (['Red' => 50, 'Blue' => 55] as $label => $price) {
    $variant = $create(
        'wool-sweater-' . strtolower($label),
        "Wool Sweater $label",
        $price,
        $label,
        Visibility::VISIBILITY_NOT_VISIBLE
    );
    $variants[] = $variant->getId();
    $values[] = ['label' => $label, 'attribute_id' => $color->getAttributeId(), 'value_index' => $colors[$label]];
}
$sweater = $om->get(ProductInterfaceFactory::class)->create();
$sweater->setTypeId('configurable')->setAttributeSetId($set->getAttributeSetId())->setSku('wool-sweater')
    ->setName('Wool Sweater')->setStatus(Status::STATUS_ENABLED)->setVisibility(Visibility::VISIBILITY_BOTH)
    ->setWebsiteIds([1])->setCategoryIds([$category->getId()])->setStockData(['is_in_stock' => 1]);
$sweater->getExtensionAttributes()
    ->setConfigurableProductOptions($om->get(ConfigurableOptions::class)->create([[
        'attribute_id' => $color->getAttributeId(),
        'code' => 'color',
        'label' => 'Color',
        'position' => 0,
        'values' => $values,
    ]]))
    ->setConfigurableProductLinks($variants);
$products->save($sweater);

foreach ($om->get(IndexerCollectionFactory::class)->create()->getItems() as $indexer) {
    $indexer->reindexAll();
}
$om->get(\Magento\Framework\App\Cache\Manager::class)->flush(['config', 'eav', 'block_html', 'full_page']);
echo "Done\n";
