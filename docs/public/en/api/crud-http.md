# Local CRUD HTTP demonstration

This guide describes the local PHP/MariaDB adapter, not a normative ARP transport contract or production service.
Follow [getting started](../getting-started/getting-started.md) to prepare the pinned contract checkout and start it.

The start command prints the path of a private state file. Set `state_file` to that path and load only the token:

```sh
state_file=/tmp/replace-with-printed-state-file.json
export ARP_DEMO_CRUD_TOKEN="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["token"])' "$state_file")"
curl -H "Authorization: Bearer $ARP_DEMO_CRUD_TOKEN" http://127.0.0.1:5300/demo/crud/metadata
```

Do not expose the state file, token or database password. The default port is 5300 and default allowed origin is
`http://127.0.0.1:4173`; adjust the request if you override the demo configuration.

```sh
curl -H "Authorization: Bearer $ARP_DEMO_CRUD_TOKEN" \
    -H 'Origin: http://127.0.0.1:4173' -H 'Content-Type: application/json' \
    -d '{"target":"demo.items","operation":"LIST","inputs":{"limit":10,"page":1}}' \
    http://127.0.0.1:5300/demo/crud/invoke
```

Use metadata to discover fields and operations for both targets. Preserve exact INTEGER and DECIMAL strings.
UPDATE requires a baseline for changed fields; DELETE requires confirmed visible values. On conflict, reload
and obtain a new decision rather than silently retrying. CORS is not authentication.

For full request examples, limits, concurrency and cleanup behavior, see the existing
[demo operational reference (Spanish)](../../../../demo/CRUD.md). Stop with `python3 demo/crud-run stop`.
