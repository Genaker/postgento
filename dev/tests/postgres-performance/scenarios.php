<?php
/**
 * Time the same Magento code on MySQL and on Postgres. Every scenario goes through collections, repositories and
 * indexers, not through SQL written for this test.
 *
 *   php dev/tests/postgres-performance/scenarios.php [--runs=5] [--only=regex] > result.jsonl
 *
 * Run it in the root of an installed shop with test data. It saves products and orders, so use a disposable database.
 */
declare(strict_types=1);

// phpcs:disable Magento2.Security.LanguageConstruct,Magento2.Functions.DiscouragedFunction
// phpcs:disable Magento2.Security.InsecureFunction -- mt_rand() with a seed gives both databases the same parameters

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Action;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Customer\Model\ResourceModel\Grid\Collection as CustomerGrid;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Indexer\Model\Indexer;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Reports\Model\ResourceModel\Order\Collection as OrderReport;
use Magento\Sales\Model\ResourceModel\Order\Grid\Collection as OrderGrid;
use Magento\Store\Model\StoreManagerInterface;

$options = getopt('', ['runs:', 'only:']);
$runs = max(1, (int)($options['runs'] ?? 5));
$only = $options['only'] ?? '';

require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$om->configure($om->get(ConfigLoaderInterface::class)->load(Area::AREA_ADMINHTML));
$connection = $om->get(ResourceConnection::class)->getConnection();
$table = fn (string $name): string => $om->get(ResourceConnection::class)->getTableName($name);

$columns = ['name', 'price', 'status', 'visibility', 'image'];
$ids = array_map('intval', $connection->fetchCol(
    $connection->select()->from($table('catalog_product_entity'), 'entity_id')->order('entity_id')
));
$simpleIds = array_map('intval', $connection->fetchCol(
    $connection->select()->from($table('catalog_product_entity'), 'entity_id')->where('type_id = ?', 'simple')
        ->where('has_options = 0')->where('required_options = 0')->order('entity_id')->limit(500)
));
if (count($ids) < 100 || count($simpleIds) < 50) {
    fwrite(STDERR, "Not enough products. Create test data first, see docs/PERFORMANCE.md.\n");
    exit(1);
}
$pick = function (int $count, array $from) {
    $result = [];
    while (count($result) < min($count, count($from))) {
        $result[$from[mt_rand(0, count($from) - 1)]] = true;
    }
    return array_keys($result);
};
$products = fn () => $om->get(CollectionFactory::class)->create()->addAttributeToSelect($columns);
$prices = fn ($collection) => array_map(fn ($item) => round((float)$item->getPrice(), 2), $collection->getItems());
$grid = fn (string $class, string $order, string $direction = 'DESC', int $page = 1, array $filter = []) =>
    function () use ($om, $class, $order, $direction, $page, $filter) {
        $collection = $om->create($class)->setOrder($order, $direction)->setPageSize(20)->setCurPage($page);
        foreach ($filter as $field => $condition) {
            $collection->addFieldToFilter($field, $condition);
        }
        return [count($collection->getItems()), $filter ? $collection->getSize() : null];
    };
$reindex = fn (string $id) => fn () => $om->create(Indexer::class)->load($id)->reindexAll() && false;

$scenarios = [
    'Products: admin list sorted by name' => fn () => [
        ($list = $products()->setOrder('name', 'ASC')->setPageSize(20)->setCurPage(mt_rand(1, 5)))->getSize(),
        count($list->getItems()),
    ],
    'Products: price range and status' => function () use ($products, $prices) {
        $from = mt_rand(1, 80);
        $list = $products()->addAttributeToFilter('price', ['from' => $from, 'to' => $from + 10])
            ->addAttributeToFilter('status', 1)->setOrder('entity_id', 'DESC')->setPageSize(20);
        return [$list->getSize(), $prices($list)];
    },
    'Products: part of name' => function () use ($products) {
        $list = $products()->addAttributeToFilter('name', ['like' => '%product ' . mt_rand(1, 9) . '%'])
            ->setOrder('entity_id', 'DESC')->setPageSize(20);
        return [$list->getSize(), count($list->getItems())];
    },
    'Products: store view values sorted by price' => function () use ($products, $prices) {
        $list = $products()->setStoreId(1)->addStoreFilter(1)->addAttributeToFilter('status', 1)
            ->addAttributeToFilter('visibility', ['in' => [2, 4]])->addAttributeToSort('price', 'ASC')->setPageSize(24);
        return [$list->getSize(), array_values($prices($list))];
    },
    'Products: load 100 with all attributes' => fn () => count(
        $om->get(CollectionFactory::class)->create()->addAttributeToSelect('*')->addIdFilter($pick(100, $ids))->getItems()
    ),
    'Products: open 50 one by one' => function () use ($om, $pick, $ids) {
        $count = 0;
        foreach ($pick(50, $ids) as $id) {
            $count += (int)(bool)$om->create(Product::class)->load($id)->getName();
        }
        return $count;
    },
    'Products: mass update of 500' => function () use ($om, $pick, $ids) {
        $om->create(Action::class)->updateAttributes(
            $pick(500, $ids),
            ['price' => mt_rand(10, 200), 'meta_title' => 'Title ' . mt_rand(1, 99999)],
            0
        );
        return null;
    },
    'Products: save 10' => function () use ($om, $pick, $simpleIds) {
        $repository = $om->get(ProductRepositoryInterface::class);
        foreach ($pick(10, $simpleIds) as $id) {
            $product = $repository->getById($id, true, 0, true);
            $repository->save($product->setPrice(mt_rand(10, 200)));
        }
        return null;
    },
    'Orders: newest first' => $grid(OrderGrid::class, 'created_at'),
    'Orders: page 3' => $grid(OrderGrid::class, 'created_at', 'DESC', 3),
    'Orders: by total' => $grid(OrderGrid::class, 'grand_total'),
    'Orders: by customer name' => $grid(OrderGrid::class, 'billing_name', 'ASC'),
    'Orders: part of email' => $grid(OrderGrid::class, 'created_at', 'DESC', 1, ['customer_email' => ['like' => '%77%']]),
    'Customers: newest first' => $grid(CustomerGrid::class, 'created_at'),
    'Customers: part of email' => $grid(CustomerGrid::class, 'entity_id', 'DESC', 1, ['email' => ['like' => '%user_7%']]),
    'Dashboard: totals of all orders' => fn () => round(
        (float)$om->create(OrderReport::class)->calculateSales()->getFirstItem()->getData('lifetime'),
        2
    ) && false,
    'Checkout: place 10 guest orders' => function () use ($om, $pick, $simpleIds) {
        $products = $om->get(ProductRepositoryInterface::class);
        $carts = $om->get(CartRepositoryInterface::class);
        $store = $om->get(StoreManagerInterface::class)->getStore(1);
        $address = ['firstname' => 'Test', 'lastname' => 'Buyer', 'street' => ['1 Main'], 'city' => 'Austin',
            'region_id' => 57, 'region' => 'Texas', 'country_id' => 'US', 'postcode' => '78701',
            'telephone' => '5551234567', 'email' => 'buyer@example.com'];
        foreach ($pick(10, $simpleIds) as $id) {
            $quote = $om->create(Quote::class)->setStore($store)->setIsActive(true)->setIsMultiShipping(false);
            $quote->addProduct($products->getById($id, false, 1, true), 1);
            $quote->setCustomerEmail($address['email'])->setCustomerIsGuest(true)->setCustomerGroupId(0)
                ->setCheckoutMethod('guest');
            $quote->getBillingAddress()->addData($address);
            $quote->getShippingAddress()->addData($address)->setCollectShippingRates(true)
                ->setShippingMethod('flatrate_flatrate');
            $carts->save($quote);
            $quote->getPayment()->setQuote($quote);
            $quote->getPayment()->importData(['method' => 'checkmo']);
            $carts->save($quote->collectTotals());
            $om->get(CartManagementInterface::class)->placeOrder($quote->getId());
        }
        return null;
    },
    'Reindex: products of categories' => $reindex('catalog_category_product'),
    'Reindex: prices' => $reindex('catalog_product_price'),
    'Reindex: stock' => $reindex('cataloginventory_stock'),
    'Reindex: filters' => $reindex('catalog_product_attribute'),
];

echo json_encode(['database' => $connection->fetchOne('SELECT version()'), 'products' => count($ids)]), "\n";
$failed = false;
foreach ($scenarios as $name => $scenario) {
    if ($only !== '' && !preg_match('~' . $only . '~i', $name)) {
        continue;
    }
    // The same seed gives both databases the same parameters. Run 0 warms the caches and is not counted.
    mt_srand(crc32($name));
    $times = $results = [];
    try {
        for ($run = 0; $run <= $runs; $run++) {
            $start = hrtime(true);
            $results[] = $scenario();
            if ($run > 0) {
                $times[] = (hrtime(true) - $start) / 1e6;
            }
        }
    } catch (Throwable $e) {
        $failed = true;
        echo json_encode(['scenario' => $name, 'error' => mb_substr($e->getMessage(), 0, 300)]), "\n";
        continue;
    }
    sort($times);
    echo json_encode([
        'scenario' => $name,
        'median' => round($times[intdiv(count($times), 2)], 2),
        'min' => round($times[0], 2),
        'max' => round(end($times), 2),
        'result' => substr(hash('sha256', json_encode($results)), 0, 12),
    ]), "\n";
}
exit($failed ? 1 : 0);
