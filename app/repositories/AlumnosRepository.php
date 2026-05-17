<?php
  declare(strict_types=1);

  namespace App\Repositories;

  use App\Utils\AppError;

  class AlumnosRepository {
    private string $collectionName;
    private string $documentBaseUrl;
    private string $runQueryUrl;

    /*Leemos el token para no estar pidiendo cada peticion */
    private static ?array $tokenCache = null;

    public function __construct(private array $firebase) {
      $this->collectionName = $firebase['collection_alumnos'] ?? 'alumnos';
      $projectId = rawurlencode($firebase['project_id']);
      $database = rawurlencode($firebase['database']);
      $this->documentBaseUrl = sprintf(
        'https://firestore.googleapis.com/v1/projects/%s/databases/%s/documents',
        $projectId,
        $database
      );
      $this->documentBaseUrl = sprintf(
        'https://firestore.googleapis.com/v1/projects/%s/databases/%s/documents:runQuery',
        $projectId,
        $database
      );
    }

    public function all(): array {
      $url = $this->collectionUrl() . '?pageSize=500';
      $response = $this->request('GET', $url);

      $documents = $response['documents'] ?? [];
      $items = [];

      foreach ($documents as $document) {
        $items[] = $this->fromDocument($document);
      }

      usort($items, fn (array $a, array $b) => strcmp(
        (string) ($a['nombreCompleto'] ?? 'a'),
        (string) ($b['nombreCompleto'] ?? 'b')
      ));
      return $items;
    }

    public function findById(string $id): ?array {
      try{
        $response = $this->request('GET', $this->documentUrl($id));
        return $this->fromDocument($response);
      }catch (AppError $e) {
        if ($e->getStatus() === 404) {
          return null;
        }
        throw $e;
      }
    }

    public function findByUsuario(string $usuario): ?array
    {
        $response = $this->request('POST', $this->runQueryUrl, [
            'structuredQuery' => [
                'from' => [
                    ['collectionId' => $this->collectionName],
                ],
                'where' => [
                    'fieldFilter' => [
                        'field' => ['fieldPath' => 'usuario'],
                        'op' => 'EQUAL',
                        'value' => $this->toFirestoreValue($usuario),
                    ],
                ],
                'limit' => 1,
            ],
        ]);

        foreach ($response as $row) {
            if (isset($row['document'])) {
                return $this->fromDocument($row['document']);
            }
        }

        return null;
    }

    public function searchByNombreCompletoPrefix(string $q): array
    {
        $endChar = json_decode('"\uF8FF"', true, 512, JSON_THROW_ON_ERROR);

        $response = $this->request('POST', $this->runQueryUrl, [
            'structuredQuery' => [
                'from' => [
                    ['collectionId' => $this->collectionName],
                ],
                'where' => [
                    'compositeFilter' => [
                        'op' => 'AND',
                        'filters' => [
                            [
                                'fieldFilter' => [
                                    'field' => ['fieldPath' => 'nombreCompleto'],
                                    'op' => 'GREATER_THAN_OR_EQUAL',
                                    'value' => $this->toFirestoreValue($q),
                                ],
                            ],
                            [
                                'fieldFilter' => [
                                    'field' => ['fieldPath' => 'nombreCompleto'],
                                    'op' => 'LESS_THAN_OR_EQUAL',
                                    'value' => $this->toFirestoreValue($q . $endChar),
                                ],
                            ],
                        ],
                    ],
                ],
                'orderBy' => [
                    [
                        'field' => ['fieldPath' => 'nombreCompleto'],
                        'direction' => 'ASCENDING',
                    ],
                ],
            ],
        ]);

        $items = [];

        foreach ($response as $row) {
            if (isset($row['document'])) {
                $items[] = $this->fromDocument($row['document']);
            }
        }

        return $items;
    }

    public function create(array $data): array
    {
        $response = $this->request('POST', $this->collectionUrl(), [
            'fields' => $this->toFirestoreFields($data),
        ]);

        return $this->fromDocument($response);
    }

    public function update(string $id, array $data): array
    {
        if ($data === []) {
            $current = $this->findById($id);

            if ($current === null) {
                throw new AppError('Alumno no encontrado', 404);
            }

            return $current;
        }

        $queryParts = [];

        foreach (array_keys($data) as $field) {
            $queryParts[] = 'updateMask.fieldPaths=' . rawurlencode($field);
        }

        $url = $this->documentUrl($id);

        if ($queryParts !== []) {
            $url .= '?' . implode('&', $queryParts);
        }

        $response = $this->request('PATCH', $url, [
            'fields' => $this->toFirestoreFields($data),
        ]);

        return $this->fromDocument($response);
    }

    private function collectionUrl(): string
    {
        return $this->documentsBaseUrl . '/' . rawurlencode($this->collectionName);
    }

    private function documentUrl(string $id): string
    {
        return $this->collectionUrl() . '/' . rawurlencode($id);
    }

    private function request(string $method, string $url, ?array $body = null): array
    {
        $ch = curl_init($url);

        $headers = [
            'Authorization: Bearer ' . $this->getAccessToken(),
            'Content-Type: application/json',
        ];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode(
                $body,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }

        curl_setopt_array($ch, $options);

        $rawResponse = curl_exec($ch);

        if ($rawResponse === false) {
            $error = curl_error($ch);
            curl_close($ch);

            throw new AppError('Error de conexión con Firestore: ' . $error, 500);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = $rawResponse !== ''
            ? json_decode($rawResponse, true)
            : [];

        if ($status >= 400) {
            $message = $decoded['error']['message'] ?? 'Error en Firestore';
            throw new AppError($message, $status);
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function getAccessToken(): string
    {
        if (
            self::$tokenCache !== null
            && isset(self::$tokenCache['access_token'], self::$tokenCache['expires_at'])
            && self::$tokenCache['expires_at'] > (time() + 60)
        ) {
            return self::$tokenCache['access_token'];
        }

        $assertion = $this->buildServiceAccountJwt();

        $ch = curl_init($this->firebase['token_uri']);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]),
        ]);

        $rawResponse = curl_exec($ch);

        if ($rawResponse === false) {
            $error = curl_error($ch);
            curl_close($ch);

            throw new AppError('No se pudo obtener access token de Firebase: ' . $error, 500);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($rawResponse, true);

        if ($status >= 400 || !is_array($decoded) || !isset($decoded['access_token'])) {
            $message = $decoded['error_description']
                ?? $decoded['error']
                ?? 'No se pudo obtener access token de Firebase';

            throw new AppError((string) $message, 500);
        }

        self::$tokenCache = [
            'access_token' => $decoded['access_token'],
            'expires_at' => time() + (int) ($decoded['expires_in'] ?? 3600),
        ];

        return self::$tokenCache['access_token'];
    }

    private function buildServiceAccountJwt(): string
    {
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
        ];

        $now = time();

        $payload = [
            'iss' => $this->firebase['client_email'],
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud' => $this->firebase['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $headerEncoded = $this->base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES));
        $payloadEncoded = $this->base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES));

        $toSign = $headerEncoded . '.' . $payloadEncoded;

        $privateKey = openssl_pkey_get_private($this->firebase['private_key']);

        if ($privateKey === false) {
            throw new AppError('No se pudo leer la llave privada de Firebase', 500);
        }

        $signature = '';
        $signed = openssl_sign($toSign, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if ($signed !== true) {
            throw new AppError('No se pudo firmar el JWT de Firebase', 500);
        }

        return $toSign . '.' . $this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function fromDocument(array $document): array
    {
        $name = $document['name'] ?? '';
        $segments = explode('/', $name);
        $id = end($segments) ?: '';

        $fields = [];

        foreach (($document['fields'] ?? []) as $key => $value) {
            $fields[$key] = $this->fromFirestoreValue($value);
        }

        return ['id' => $id] + $fields;
    }

    private function fromFirestoreValue(array $value): mixed
    {
        if (array_key_exists('stringValue', $value)) {
            return $value['stringValue'];
        }

        if (array_key_exists('booleanValue', $value)) {
            return (bool) $value['booleanValue'];
        }

        if (array_key_exists('integerValue', $value)) {
            return (int) $value['integerValue'];
        }

        if (array_key_exists('doubleValue', $value)) {
            return (float) $value['doubleValue'];
        }

        if (array_key_exists('nullValue', $value)) {
            return null;
        }

        if (array_key_exists('timestampValue', $value)) {
            return $value['timestampValue'];
        }

        if (array_key_exists('mapValue', $value)) {
            $result = [];
            $fields = $value['mapValue']['fields'] ?? [];

            foreach ($fields as $field => $fieldValue) {
                $result[$field] = $this->fromFirestoreValue($fieldValue);
            }

            return $result;
        }

        if (array_key_exists('arrayValue', $value)) {
            $result = [];

            foreach (($value['arrayValue']['values'] ?? []) as $item) {
                $result[] = $this->fromFirestoreValue($item);
            }

            return $result;
        }

        return null;
    }

    private function toFirestoreFields(array $data): array
    {
        $fields = [];

        foreach ($data as $key => $value) {
            $fields[$key] = $this->toFirestoreValue($value);
        }

        return $fields;
    }

    private function toFirestoreValue(mixed $value): array
    {
        if ($value === null) {
            return ['nullValue' => null];
        }

        if (is_bool($value)) {
            return ['booleanValue' => $value];
        }

        if (is_int($value)) {
            return ['integerValue' => (string) $value];
        }

        if (is_float($value)) {
            return ['doubleValue' => $value];
        }

        if (is_string($value)) {
            return ['stringValue' => $value];
        }

        if (is_array($value)) {
            if ($this->isAssoc($value)) {
                $fields = [];

                foreach ($value as $k => $v) {
                    $fields[(string) $k] = $this->toFirestoreValue($v);
                }

                return [
                    'mapValue' => [
                        'fields' => $fields,
                    ],
                ];
            }

            $values = [];

            foreach ($value as $item) {
                $values[] = $this->toFirestoreValue($item);
            }

            return [
                'arrayValue' => [
                    'values' => $values,
                ],
            ];
        }

        return ['stringValue' => (string) $value];
    }

    private function isAssoc(array $array): bool
    {
        return array_keys($array) !== range(0, count($array) - 1);
    }
  }

?>