<?php

declare(strict_types=1);

require __DIR__ . '/discovery.php';

use Alxarafe\Arp\Dictionary\Configuration\ApplicationCatalog;
use Alxarafe\Arp\Dictionary\Cds\CrudApiProfile;
use Alxarafe\Arp\Dictionary\Internal\{Parser,Schema};
use Arp\Tests\Contract;

Contract::same(
    file_get_contents(__DIR__ . '/../src/Cds/schemas/api/v1/metadata.schema.json'),
    file_get_contents($contract->root . '/schemas/api/v1/metadata.schema.json'),
    'Pinned API metadata schema'
);

$base = sys_get_temp_dir() . '/arp-api-' . bin2hex(random_bytes(8));
tree(__DIR__ . '/fixtures/application-items', $base);
try {
    // The public alias differs from the entity and projection. The transport must never infer either.
    $publication = $base . '/config/publications.yaml';
    file_put_contents($publication, str_replace('demo.items:', 'inventory.widgets:', file_get_contents($publication)));
    $catalog = new ApplicationCatalog($base, $registry, true);
    $active = $catalog->targets();
    $context = ['identity' => 'tester', 'policyRevision' => '1'];
    $denied = [];
    $readFields = ['id','code','rating'];
    $writeFields = $readFields;
    $technical = true;
    $probes = 0;
    $authorizer = static function ($target, $operation, $context) use (&$denied, &$readFields, &$writeFields): array {
        return ['allowed' => !in_array($operation, $denied, true) && $context['identity'] === 'tester',
            'fields' => $readFields, 'writableFields' => $writeFields, 'equalities' => new stdClass()];
    };
    $profile = new CrudApiProfile($catalog, $active, $authorizer, static function () use (&$technical, &$probes): bool {
        ++$probes;
        return $technical;
    });
    $metadata = $profile->metadata('inventory.widgets', $context);
    foreach (['metadata' => $metadata, 'targets' => $profile->targets($context)] as $kind => $document) {
        $schema = $contract->load('schemas/api/v1/' . $kind . '.schema.json');
        Contract::need(Schema::accepts(Parser::parse(json_encode($document), 'json'), $schema, $schema), $kind . ' schema');
    }
    Contract::same($metadata['identity'], ['kind' => 'components', 'fields' => ['id']], 'Resolved identity');
    Contract::same(array_column($metadata['fields'], 'name'), ['id','code','rating'], 'Projection order');
    Contract::same($metadata['operations'], ['LIST','GET','CREATE','UPDATE','DELETE'], 'Complete capability flow');
    Contract::need(!in_array('UPDATE', $metadata['fields'][0]['operations'], true), 'No key update');
    Contract::need($metadata['fields'][0]['requiredOnCreate'], 'Explicit identity presence');
    Contract::need(!isset($metadata['fields'][0]['constraints']->bits), 'No storage capacity members');
    Contract::same($profile->metadata('internal.unknown', $context), null, 'Unknown unavailable');
    Contract::same($profile->metadata('inventory.widgets', ['identity' => 'other', 'policyRevision' => '1']), null, 'Denied unavailable');
    $denied = ['GET'];
    Contract::same($profile->metadata('inventory.widgets', $context)['operations'], ['LIST'], 'No unrecoverable writes');
    $denied = ['CREATE','DELETE'];
    Contract::same($profile->metadata('inventory.widgets', $context)['operations'], ['LIST','GET','UPDATE'], 'Restricted operations');
    $denied = [];
    $writeFields = ['code'];
    $restricted = $profile->metadata('inventory.widgets', $context);
    Contract::need(!in_array('CREATE', $restricted['operations'], true), 'Hidden required inputs remove CREATE');
    Contract::same($restricted['fields'][2]['operations'], ['LIST','GET'], 'Restricted field writes');
    Contract::need(!array_filter($restricted['fields'], static fn($f) => $f['requiredOnCreate']), 'No CREATE presence');
    $readFields = ['id','code'];
    Contract::same($profile->metadata('inventory.widgets', $context), null, 'No partial projection authorization');
    $readFields = $writeFields = ['id','code','rating'];
    $technical = false;
    Contract::same($profile->targets($context)['targets'], [], 'Unknown technical capabilities fail closed');
    $technical = true;
    $limited = $active;
    $limited['inventory.widgets']['operations'] = ['GET'];
    Contract::same((new CrudApiProfile($catalog, $limited, $authorizer, static fn() => true))
        ->metadata('inventory.widgets', $context)['operations'], ['GET'], 'Technical activation intersection');
    $snapshotData = $catalog->resolve()->projection();
    $mutable = new class ($catalog->resolve()) implements \Alxarafe\Arp\Dictionary\Cds\ReadCatalog {
        public function __construct(public \Alxarafe\Arp\Dictionary\Cds\ReadResult $snapshot)
        {
        }
        public function resolve(): \Alxarafe\Arp\Dictionary\Cds\ReadResult
        {
            return $this->snapshot;
        }
        public function current(): ?\Alxarafe\Arp\Dictionary\Cds\ReadResult
        {
            return $this->snapshot;
        }
        public function generation(): int
        {
            return 1;
        }
        public function publishRead($expected, \Closure $publish): mixed
        {
            return $publish();
        }
    };
    $synthetic = new CrudApiProfile($mutable, $active, $authorizer, static fn() => true);
    // These are host-model gates with a deterministic probe, not proof of SQL support for these variants.
    $model = $snapshotData->models[0];
    $model->fields[0]->physical->nullable = true;
    $model->fields[2]->physical->nullable = true;
    $mutable->snapshot = new \Alxarafe\Arp\Dictionary\Cds\ReadResult((array)$snapshotData);
    $presence = $synthetic->metadata('inventory.widgets', $context);
    Contract::need($presence['fields'][0]['requiredOnCreate'], 'Nullable key still requires explicit presence');
    Contract::need(!$presence['fields'][2]['requiredOnCreate'], 'Nullable non-key has proven null omission');
    $model->fields[0]->physical->identity = true;
    $mutable->snapshot = new \Alxarafe\Arp\Dictionary\Cds\ReadResult((array)$snapshotData);
    Contract::same($synthetic->metadata('inventory.widgets', $context)['operations'], ['LIST','GET'], 'Generated identity disabled');
    $model->fields[0]->physical->identity = false;
    $model->physical->primaryKey = ['rating','id'];
    $mutable->snapshot = new \Alxarafe\Arp\Dictionary\Cds\ReadResult((array)$snapshotData);
    $compound = $synthetic->metadata('inventory.widgets', $context);
    Contract::same($compound['identity']['fields'], ['rating','id'], 'Compound key order differs from display');
    Contract::same($compound['operations'], ['LIST','GET'], 'No compound writes promised');
    $model->physical->primaryKey = ['private_key'];
    $mutable->snapshot = new \Alxarafe\Arp\Dictionary\Cds\ReadResult((array)$snapshotData);
    Contract::same($synthetic->metadata('inventory.widgets', $context), null, 'No opaque identity promised');
    $renamed = $catalog->resolve()->projection();
    $names = ['id' => 'reference', 'code' => 'title', 'rating' => 'score'];
    foreach ($renamed->models[0]->fields as $field) {
        $field->name = $names[$field->name];
    }
    $renamed->models[0]->physical->primaryKey = ['reference'];
    foreach ($renamed->projections as $projection) {
        foreach ($projection->fields as $field) {
            $field->name = $names[$field->name];
        }
    }
    $readFields = $writeFields = array_values($names);
    $renamedActive = $active;
    $renamedActive['inventory.widgets']['fields'] = $readFields;
    $mutable->snapshot = new \Alxarafe\Arp\Dictionary\Cds\ReadResult((array)$renamed);
    $renamedProfile = new CrudApiProfile($mutable, $renamedActive, $authorizer, static fn() => true);
    Contract::same(
        array_column($renamedProfile->metadata('inventory.widgets', $context)['fields'], 'name'),
        $readFields,
        'No concrete field dependency'
    );
    $hidden = clone $renamed->models[0]->fields[1];
    $hidden->name = 'private_requirement';
    $hidden->physical = clone $hidden->physical;
    $hidden->physical->nullable = false;
    $renamed->models[0]->fields[] = $hidden;
    $mutable->snapshot = new \Alxarafe\Arp\Dictionary\Cds\ReadResult((array)$renamed);
    $safe = $renamedProfile->metadata('inventory.widgets', $context);
    Contract::same($safe['operations'], ['LIST','GET','UPDATE'], 'Hidden requirement removes CREATE and DELETE');
    Contract::same(array_column($safe['fields'], 'name'), $readFields, 'Hidden field never disclosed');
    file_put_contents($publication, "apiVersion: arp.publications/v1\npublications: {}\n");
    $catalog->load();
    Contract::same($profile->targets($context)['targets'], [], 'Publication revocation overrides stale activation');
    Contract::need($probes > 0, 'Technical evidence required');
} finally {
    erase($base);
}
echo "PASS generic API schemas, alias, authorization, fields, presence, publication and technical gates\n";
