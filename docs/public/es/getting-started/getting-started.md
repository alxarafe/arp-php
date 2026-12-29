# Primeros pasos

[English](../../en/getting-started/getting-started.md)

ARP-PHP proporciona infraestructura reutilizable de validación de diccionarios, metadatos de recursos y CRUD
para aplicaciones empresariales. Es una biblioteca, no un ERP completo ni un framework web.

## Instalación desde el código fuente

Utiliza PHP 8.5 o posterior y Composer. Solo se necesitan los controladores del proveedor seleccionado. Desde la raíz del repositorio:

```sh
composer install
```

Ejecuta el [ejemplo mínimo de diccionario](../../../../README_es.md#uso-de-la-biblioteca) después de cargar
`vendor/autoload.php`. El ejemplo valida una cadena decimal exacta sin utilizar una base de datos.

## Prueba dos recursos con Docker

Instala Docker y Python 3. Desde la raíz de ARP-PHP, crea una copia independiente del contrato en la revisión fijada:

```sh
contract_dir="$(mktemp -d)/arp-contract"
git clone https://github.com/alxarafe/arp-contract.git "$contract_dir"
git -C "$contract_dir" checkout --detach "$(cat write-contract.ref)"
export ARP_WRITE_CONTRACT_PATH="$contract_dir"
python3 demo/crud-run check-resources
```

La comprobación crea contenedores HTTP y MariaDB aislados, prueba `demo.items` y `demo.customers` y detiene
sus recursos al finalizar. No requiere PHP en el equipo. La copia del contrato queda disponible para otras pruebas.

Para uso interactivo, ejecuta `python3 demo/crud-run start` y posteriormente `python3 demo/crud-run stop` desde
la misma raíz. El servicio HTTP escucha exclusivamente en la interfaz local. Consulta la
[guía HTTP (English)](../../en/api/crud-http.md) para las credenciales y peticiones. No es un servicio de producción.

Continúa con [validación de diccionarios (English)](../../en/dictionary/validation.md) y
[publicación de recursos (English)](../../en/resources/publication.md).
