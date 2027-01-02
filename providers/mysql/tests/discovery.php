<?php

declare(strict_types=1);

use Alxarafe\Arp\Cds\Physical\MySqlObservationProvider;

require __DIR__ . '/../../../vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

$password = getenv('ARP_DB_PASSWORD') ?: throw new RuntimeException('Password required');
$token = getenv('ARP_CDS_RUN_TOKEN') ?: throw new RuntimeException('Owner required');
$connect = static fn() => new PDO('mysql:host=db;dbname=arpcds;charset=utf8mb4', 'root', $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_STRINGIFY_FETCHES => true,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$db = $connect();
check($db->query('SELECT token FROM __arp_cds_test_owner')->fetchColumn() === $token, 'Owned database');
$db->exec('CREATE TABLE parent (id INT PRIMARY KEY) ENGINE=InnoDB');
$db->exec("CREATE TABLE facts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT, absent_value INT NOT NULL, nullable_value INT DEFAULT NULL,
    literal_value INT DEFAULT 7, literal_null VARCHAR(10) DEFAULT 'NULL',
    label VARCHAR(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin COMMENT 'Label',
    amount DECIMAL(12,2), stamp DATETIME(3) DEFAULT CURRENT_TIMESTAMP(3),
    virtual_value INT GENERATED ALWAYS AS (literal_value + 1) VIRTUAL,
    stored_value INT GENERATED ALWAYS AS (literal_value + 2) STORED,
    CONSTRAINT ck_enforced CHECK (amount >= 0) ENFORCED,
    CONSTRAINT ck_unenforced CHECK (literal_value < 100) NOT ENFORCED,
    CONSTRAINT fk_parent FOREIGN KEY (parent_id) REFERENCES parent(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX ix_order (label(8) DESC, id ASC) COMMENT 'ordered prefix',
    INDEX ix_hidden (amount) INVISIBLE,
    INDEX ix_expression ((LOWER(label)))
) ENGINE=InnoDB ROW_FORMAT=DYNAMIC COMMENT='Discovery qualification'");
$provider = new MySqlObservationProvider($connect, 'qualification', 'facts', 'arpcds', 'facts');
$snapshot = $provider->discover();
$catalogs = [
    'columns' => ['COLUMNS', 'ORDINAL_POSITION'],
    'constraints' => ['TABLE_CONSTRAINTS', 'BINARY CONSTRAINT_NAME, CONSTRAINT_TYPE'],
    'referentialConstraints' => ['REFERENTIAL_CONSTRAINTS', 'BINARY CONSTRAINT_NAME'],
    'keys' => ['KEY_COLUMN_USAGE', 'BINARY CONSTRAINT_NAME, ORDINAL_POSITION'],
    'indexes' => ['STATISTICS', 'BINARY INDEX_NAME, SEQ_IN_INDEX'],
];
foreach ($catalogs as $group => [$catalog, $order]) {
    $fields = array_keys($snapshot[$group][0]);
    $select = implode(', ', array_map(static fn($field) => $field === 'IS_GENERATED'
        ? "CASE WHEN GENERATION_EXPRESSION <> '' THEN 'ALWAYS' ELSE 'NEVER' END AS IS_GENERATED"
        : '`' . $field . '`', $fields));
    $schema = $group === 'referentialConstraints' ? 'CONSTRAINT_SCHEMA' : 'TABLE_SCHEMA';
    $native = $db->query("SELECT $select FROM information_schema.$catalog
        WHERE $schema = 'arpcds' AND TABLE_NAME = 'facts' ORDER BY $order")->fetchAll(PDO::FETCH_ASSOC);
    check($native === $snapshot[$group], 'Native catalog equivalence: ' . $group);
}
$columns = array_column($snapshot['columns'], null, 'COLUMN_NAME');
check($columns['literal_value']['COLUMN_DEFAULT'] === '7', 'Literal default');
check($columns['literal_null']['COLUMN_DEFAULT'] === 'NULL', 'String NULL default');
check($columns['absent_value']['COLUMN_DEFAULT'] === null, 'Absent default');
check($columns['nullable_value']['COLUMN_DEFAULT'] === null, 'Native NULL default representation');
check(str_contains(strtolower($columns['stamp']['COLUMN_DEFAULT']), 'current_timestamp'), 'Expression default');
check($columns['stamp']['DATETIME_PRECISION'] === '3', 'Temporal precision');
check($columns['amount']['NUMERIC_PRECISION'] === '12' && $columns['amount']['NUMERIC_SCALE'] === '2', 'Decimal');
check(str_contains($columns['id']['COLUMN_TYPE'], 'unsigned'), 'Unsigned integer');
check($columns['label']['CHARACTER_MAXIMUM_LENGTH'] === '40', 'Character length');
check($columns['label']['CHARACTER_OCTET_LENGTH'] === '160', 'Octet length');
check($columns['label']['COLLATION_NAME'] === 'utf8mb4_bin', 'Collation');
foreach (['virtual_value' => 'VIRTUAL', 'stored_value' => 'STORED'] as $name => $kind) {
    check($columns[$name]['IS_GENERATED'] === 'ALWAYS', 'Generated: ' . $name);
    check(str_contains($columns[$name]['EXTRA'], $kind), 'Generation kind: ' . $name);
    check($columns[$name]['GENERATION_EXPRESSION'] !== '', 'Generation expression: ' . $name);
}
$constraints = array_column($snapshot['constraints'], null, 'CONSTRAINT_NAME');
check($constraints['ck_enforced']['ENFORCED'] === 'YES', 'Enforced CHECK');
check($constraints['ck_unenforced']['ENFORCED'] === 'NO', 'Not enforced CHECK');
check(count($snapshot['checks']) === 2, 'Both CHECK expressions retained');
$references = array_column($snapshot['referentialConstraints'], null, 'CONSTRAINT_NAME');
check($references['fk_parent']['UPDATE_RULE'] === 'CASCADE', 'Update action');
check($references['fk_parent']['DELETE_RULE'] === 'SET NULL', 'Delete action');
$indexes = [];
foreach ($snapshot['indexes'] as $row) {
    $indexes[$row['INDEX_NAME']][] = $row;
}
check($indexes['ix_hidden'][0]['IS_VISIBLE'] === 'NO', 'Invisible index');
check($indexes['ix_expression'][0]['EXPRESSION'] !== null, 'Functional index expression');
check($indexes['ix_order'][0]['SUB_PART'] === '8', 'Index prefix');
check($indexes['ix_order'][0]['COLLATION'] === 'D', 'Descending index part');
check($indexes['ix_order'][1]['COLLATION'] === 'A', 'Ascending index part');
$physical = $provider->physicalFromDiscovery($snapshot);
check($physical == $provider->observe(), 'Physical transformation equivalence');
check(!isset($physical->indexes), 'Unrepresentable index set not asserted as complete');
foreach (['informative' => $snapshot, 'physical' => $physical] as $name => $document) {
    echo 'EVIDENCE ' . $name . ' ' . base64_encode(json_encode($document, JSON_THROW_ON_ERROR)) . PHP_EOL;
}
echo 'EVIDENCE ddl ' . base64_encode($db->query('SHOW CREATE TABLE facts')->fetch(PDO::FETCH_NUM)[1]) . PHP_EOL;
echo 'PASS: MySQL discovery qualification' . PHP_EOL;
