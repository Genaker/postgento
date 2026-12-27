<?php

/**
 * The data of the browser tests: a category with three simple products and a configurable one with two colors,
 * two customers and an order of each.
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
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Indexer\Model\Indexer\CollectionFactory as IndexerCollectionFactory;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartInterfaceFactory;

require getcwd() . '/app/bootstrap.php';

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$products = $om->get(ProductRepositoryInterface::class);
try {
    $products->get('wool-sweater');
    echo "The data is already there\n";
    exit(0);
} catch (NoSuchEntityException) {
    echo "Creating the products, customers and orders\n";
}

$attributes = $om->get(ProductAttributeRepositoryInterface::class);
$options = $om->get(ProductAttributeOptionManagementInterface::class);
$color = $attributes->get('color');
$group = $om->create(\Magento\Catalog\Model\Product::class)->getDefaultAttributeSetId();
$set = $om->get(\Magento\Eav\Api\AttributeSetRepositoryInterface::class)->get($group);
$om->get(ProductAttributeManagementInterface::class)
    ->assign($set->getAttributeSetId(), $set->getDefaultGroupId(), 'color', 100);
$colors = [];
foreach (['Red', 'Blue'] as $position => $label) {
    $colors[$label] = (int)$options->add(
        'color',
        $om->get(AttributeOptionInterfaceFactory::class)->create()->setLabel($label)->setSortOrder($position + 1)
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

// The stock of the products was read before the reindex and is kept in memory: start again, as the next request does
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$products = $om->get(ProductRepositoryInterface::class);
$carts = $om->get(CartRepositoryInterface::class);
$people = [
    ['Grace', 'Hopper', 'grace.hopper@example.com', 'cotton-shirt', 1],
    ['Alan', 'Turing', 'alan.turing@example.com', 'silk-scarf', 3],
];
foreach ($people as [$firstName, $lastName, $email, $sku, $qty]) {
    $customer = $om->get(CustomerInterfaceFactory::class)->create();
    $customer->setFirstname($firstName)->setLastname($lastName)->setEmail($email)->setWebsiteId(1)->setStoreId(1);
    $customer = $om->get(CustomerRepositoryInterface::class)->save($customer);

    $cart = $om->get(CartInterfaceFactory::class)->create();
    $cart->setStoreId(1)->assignCustomer($customer);
    $cart->addProduct($products->get($sku, false, 1), $qty);
    $address = [
        'firstname' => $firstName,
        'lastname' => $lastName,
        'street' => '1 Congress Avenue',
        'city' => 'Austin',
        'region_id' => 57,
        'postcode' => '78701',
        'country_id' => 'US',
        'telephone' => '5555555555',
    ];
    $cart->getBillingAddress()->addData($address);
    $cart->getShippingAddress()->addData($address)->setCollectShippingRates(true)->setShippingMethod('flatrate_flatrate');
    $cart->getPayment()->setMethod('checkmo');
    $carts->save($cart->collectTotals());
    $om->get(CartManagementInterface::class)->placeOrder($cart->getId());
}
// Cron does this in a real shop
$om->get(IndexerRegistry::class)->get('customer_grid')->reindexAll();

$config = $om->get(WriterInterface::class);
// Pages of the admin can be opened by their address, and no question about usage data covers them
$config->save('admin/security/use_form_key', '0');
$config->save('admin/usage/enabled', '0');
// Tests that run at the same time log in as the same administrator
$config->save('admin/security/admin_account_sharing', '1');
// Long texts are typed into plain fields
$config->save('cms/wysiwyg/enabled', 'disabled');
$om->get(\Magento\Framework\App\Cache\Manager::class)->flush(['config', 'eav', 'block_html', 'full_page']);
echo "Done\n";
