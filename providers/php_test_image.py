"""Resolve and verify the exact local PHP test image before allocating database resources."""
import json
import subprocess


def add_php_arguments(parser):
    parser.add_argument('--php-image', default='arp-php-test:php85-local')
    parser.add_argument('--php-version', default='8.5',
                        help='Expected PHP major.minor or exact major.minor.patch')


def verify_php_image(image, expected):
    image_id = subprocess.check_output(
        ['docker', 'image', 'inspect', '--format', '{{.Id}}', image], text=True).strip()
    version = subprocess.check_output(
        ['docker', 'run', '--rm', '--pull=never', '--network=none', '--entrypoint', 'php',
         image_id, '-r', 'echo PHP_VERSION;'], text=True).strip()
    if version != expected and not (expected.count('.') == 1 and version.startswith(expected + '.')):
        raise RuntimeError(f'Expected PHP {expected}, found {version} in {image}')
    evidence = {'phpImage': image, 'phpImageId': image_id, 'phpVersion': version}
    print(json.dumps(evidence), flush=True)
    return evidence
