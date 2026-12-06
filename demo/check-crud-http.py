#!/usr/bin/env python3
"""Real HTTP checks. Run only against an isolated demo initialized from its 30-row CSV."""
import csv
import io
from pathlib import Path
import json
import os
import time
import urllib.error
import urllib.request

URL = os.environ.get('ARP_DEMO_URL', 'http://127.0.0.1:' + os.environ.get('ARP_DEMO_PORT', '5300'))
TOKEN = os.environ['ARP_DEMO_CRUD_TOKEN']
ORIGIN = os.environ.get('ARP_DEMO_ORIGIN', 'http://127.0.0.1:4173')
MINIMAL = os.environ.get('ARP_DEMO_MINIMAL') == '1'
COUNT = 0


def request(path, body=None, expected=200, headers=None, raw=None):
    global COUNT
    h = {'Authorization': 'Bearer ' + TOKEN, 'Origin': ORIGIN, 'Content-Type': 'application/json'}
    if headers:
        for key, value in headers.items():
            if value is None:
                h.pop(key, None)
            else:
                h[key] = value
    data = raw if raw is not None else (json.dumps(body).encode() if body is not None else None)
    req = urllib.request.Request(URL + path, data=data, headers=h)
    try:
        result = urllib.request.urlopen(req, timeout=20)
    except urllib.error.HTTPError as error:
        result = error
    payload = json.loads(result.read())
    if path.startswith('/demo/crud/'):
        assert result.headers.get('Cache-Control') == 'no-store'
    assert result.status == expected, (result.status, payload, expected)
    COUNT += 1
    return payload


def invoke(op, inputs, expected=200, target='demo.items', **kwargs):
    return request('/demo/crud/invoke', {'target': target, 'operation': op, 'inputs': inputs}, expected, **kwargs)


def key(ident):
    return {'components': [{'field': 'id', 'type': 'INTEGER', 'value': str(ident)}]}


def get(ident):
    return invoke('GET', {'key': key(ident)})['output']


def update(ident, changes, baseline, expected=200):
    return invoke('UPDATE', {'key': key(ident), 'changes': changes, 'baseline': baseline}, expected)


for attempt in range(60):
    try:
        urllib.request.urlopen(URL + '/demo/info', timeout=1).close()
        break
    except (OSError, urllib.error.URLError):
        time.sleep(0.5)
else:
    raise RuntimeError('HTTP startup timeout')

info = request('/demo/info')
assert 'dictionary.validate' in info['capabilities'] and 'crud.invoke' in info['capabilities']
request('/demo/dictionary/elements')
assert info['crudProtocol'] == 'arp-demo-php-crud/2'
targets = request('/demo/crud/targets')
targets['targets'].sort(key=lambda target: target['target'])
assert targets == {'apiVersion': 'arp.targets/v1', 'demoProtocol': 'arp-demo-php-crud/2', 'targets': [{'target': 'demo.customers', 'label': 'demo.customers'}, {'target': 'demo.items', 'label': 'demo.items'}]}
request('/demo/crud/metadata', expected=400)
request('/demo/crud/metadata?target=demo.items&target=demo.items', expected=400)
request('/demo/crud/targets?target=demo.items', expected=400)
assert request('/demo/crud/metadata?target=other', expected=404) == request(
    '/demo/crud/metadata?target=demo.items.public', expected=404)
request('/demo/crud/metadata?target=null', expected=404)
request('/demo/crud/metadata?target=demo.items&unknown=1', expected=400)
request('/demo/crud/targets', expected=403, headers={'Authorization': None})
request('/demo/crud/metadata?target=demo.items', expected=403, headers={'Authorization': None})
meta = request('/demo/crud/metadata?target=demo.items')
assert meta['apiVersion'] == 'arp.metadata/v1' and meta['demoProtocol'] == 'arp-demo-php-crud/2'
assert meta['identity'] == {'kind': 'components', 'fields': ['id']}
assert 'projection' not in meta
assert all(f['requiredOnCreate'] for f in meta['fields'])
assert 'UPDATE' not in meta['fields'][0]['operations']
assert meta['operations'] == ['LIST', 'GET', 'CREATE', 'UPDATE', 'DELETE']
assert {f['name'] for f in meta['fields']} == {'id', 'code', 'rating'}
assert 'physical' not in json.dumps(meta)
assert next(f for f in meta['fields'] if f['name'] == 'rating')['constraints']['maximum'] == (
    '127' if MINIMAL else '10')
all_rows = invoke('LIST', {'limit': 100})['output']['records']
assert len(all_rows) == 30
expected_seed = list(csv.DictReader(io.StringIO(
    (Path(__file__).parent / 'seed/demo.items.csv').read_text()), delimiter=';'))
assert [row['values'] for row in all_rows] == expected_seed
paged = []
for page in range(1, 6):
    result = invoke('LIST', {'limit': 7, 'page': page})['output']
    paged += result['records']
assert paged == all_rows
assert invoke('LIST', {'limit': 7, 'page': 99})['output']['records'] == []
assert get(3)['record']['values']['code'] == 'CÓDIGO-03'
assert get(2)['record']['values']['code'] == 'A;002'
assert get(99999) == {'found': False}

ident = '90001'
values = {'id': ident, 'code': 'HTTP-CREATE', 'rating': '5'}
invoke('CREATE', {'values': values})
assert get(ident)['record']['values'] == values
# A second HTTP request rebuilds the host and sees the committed MariaDB record.
update(ident, {'rating': '6'}, {'rating': '5'})
assert get(ident)['record']['values'] == dict(values, rating='6')
conflict = update(ident, {'rating': '7'}, {'rating': '5'}, 409)
assert conflict['status'] == 'conflict' and conflict['conflicts'][0]['field'] == 'rating'
assert get(ident)['record']['values']['rating'] == '6'
# Unchanged columns are preserved even when another column changed since the displayed record.
update(ident, {'code': 'HTTP-UPDATED'}, {'code': 'HTTP-CREATE'})
shown = get(ident)['record']['values']
update(ident, {'rating': '8'}, {'rating': '6'})
rejected = invoke('DELETE', {'key': key(ident), 'confirmedValues': shown}, 409)
assert rejected['status'] == 'conflict'
assert get(ident)['record']['values']['rating'] == '8'
shown = get(ident)['record']['values']
invoke('DELETE', {'key': key(ident), 'confirmedValues': {'id': ident}}, 409)
assert invoke('DELETE', {'key': key(ident), 'confirmedValues': shown})['output']['deleted'] is True
assert get(ident) == {'found': False}
assert len(invoke('LIST', {'limit': 100})['output']['records']) == 30

invoke('CREATE', {'values': {'id': '90002', 'code': 'BAD', 'rating': '128' if MINIMAL else '11'}}, 422)
assert not get(90002)['found']
invoke('CREATE', {'values': {'id': 90002, 'code': 'BAD', 'rating': '5'}}, 422)
invoke('DELETE', {'key': key(1), 'precondition': {'reference': 'forged'}}, 400)
invoke('UPDATE', {'key': key(1), 'changes': {'rating': '3'}, 'baseline': {'rating': '5'},
                  'confirmation': 'forged'}, 400)
invoke('LIST', {'limit': 101}, 422)
invoke('LIST', {'page': 101}, 400)
invoke('LIST', {'database': 'other'}, 400)
invoke('GET', {'key': {'components': [{'field': 'id', 'type': 'INTEGER', 'value': '1 OR 1=1'}]}}, 422)
request('/demo/crud/invoke', {'target': 'other', 'operation': 'LIST', 'inputs': {}}, 404)
request('/demo/crud/invoke', expected=400, raw=b'{"target":"demo.items","target":"other"}')
request('/demo/crud/invoke', expected=400, raw=b'{"target":"demo.items","operation":"LIST","inputs":{"limit":1,"limit":2}}')
request('/demo/crud/invoke', expected=400, raw=b'[]')
request('/demo/crud/invoke', expected=400, raw=b'{')
request('/demo/crud/invoke', expected=413, raw=b' ' * 65537)
request('/demo/crud/invoke', expected=415, raw=b'{}', headers={'Content-Type': 'text/plain'})
invoke('LIST', {}, 403, headers={'Authorization': None})
invoke('LIST', {}, 403, headers={'Authorization': 'Bearer invalid'})
invoke('LIST', {}, 403, headers={'Origin': 'https://attacker.invalid'})
invoke('LIST', {}, 403, headers={'Origin': 'null'})
invoke('LIST', {}, 403, headers={'Origin': None})
invoke('CREATE', {'values': {'id': 90002, 'code': 'BLOCKED', 'rating': '5'}}, 403,
       headers={'Sec-Fetch-Site': 'cross-site'})
assert not get(90002)['found']
print(f'PASS {COUNT} real HTTP/MariaDB requests; 30 seed rows preserved')

# A second resource uses the same transport and host with independently discovered metadata.
customer_meta = request('/demo/crud/metadata?target=demo.customers')
assert customer_meta['identity'] == {'kind': 'components', 'fields': ['id']}
assert customer_meta['operations'] == meta['operations']
assert {f['name'] for f in customer_meta['fields']} == {'id', 'name'}
name = next(f for f in customer_meta['fields'] if f['name'] == 'name')
assert name['type'] == 'STRING' and name['constraints']['maximumLength'] == 100
assert name['nullable'] is False and name['requiredOnCreate'] is True
assert 'physical' not in json.dumps(customer_meta)


def customers(op, inputs, expected=200):
    return invoke(op, inputs, expected, target='demo.customers')


seed_customers = customers('LIST', {'limit': 100})['output']['records']
assert len(seed_customers) == 3
assert customers('GET', {'key': key(1)})['output']['record']['values'] == {'id': '1', 'name': 'Ada'}
assert get(1)['record']['values'] != {'id': '1', 'name': 'Ada'}
customer = {'id': '90003', 'name': 'N' * 100}
item = {'id': '90003', 'code': 'ISOLATED', 'rating': '5'}
customers('CREATE', {'values': customer})
invoke('CREATE', {'values': item})
assert customers('GET', {'key': key(90003)})['output']['record']['values'] == customer
assert get(90003)['record']['values'] == item
customers('UPDATE', {'key': key(90003), 'changes': {'name': 'Updated'}, 'baseline': {'name': customer['name']}})
assert customers('GET', {'key': key(90003)})['output']['record']['values']['name'] == 'Updated'
assert get(90003)['record']['values'] == item
customers('CREATE', {'values': {'id': '90004', 'name': 'X' * 101}}, 422)
customers('CREATE', {'values': {'id': '90004', 'name': None}}, 422)
customers('CREATE', {'values': {'id': '90004'}}, 422)
customers('UPDATE', {'key': key(90003), 'changes': {'name': 'X' * 101}, 'baseline': {'name': 'Updated'}}, 422)
assert customers('GET', {'key': key(90004)})['output'] == {'found': False}
customers('DELETE', {'key': key(90003), 'confirmedValues': {'id': '90003', 'name': 'Updated'}})
assert customers('GET', {'key': key(90003)})['output'] == {'found': False}
assert get(90003)['record']['values'] == item
invoke('DELETE', {'key': key(90003), 'confirmedValues': item})
assert customers('LIST', {'limit': 100})['output']['records'] == seed_customers
assert invoke('LIST', {'limit': 100})['output']['records'] == all_rows
request('/demo/crud/invoke', {'target': 'demo.customers', 'operation': 'LIST', 'inputs': {},
                             'connection': 'primary'}, 400)
customers('LIST', {'table': 'items'}, 400)
print(f'PASS {COUNT} HTTP/MariaDB requests; both resources isolated and all seed records preserved')
