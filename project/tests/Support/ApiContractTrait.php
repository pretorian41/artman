<?php

declare(strict_types=1);

namespace App\Tests\Support;

use JsonSchema\Constraints\Constraint;
use JsonSchema\SchemaStorage;
use JsonSchema\Validator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Yaml\Yaml;

/**
 * Validates API responses against the schemas in openapi/v1.yaml so the docs cannot drift from the code.
 */
trait ApiContractTrait
{
    private const string OPENAPI_URI = 'file:///openapi/v1.yaml';

    private static ?SchemaStorage $openApiSchemas = null;

    /**
     * @param non-empty-string $contentType
     *
     * @return array<string, mixed> decoded response
     */
    protected static function assertResponseMatchesSchema(Response $response, string $schemaName, string $contentType = 'application/json'): array
    {
        self::assertStringStartsWith($contentType, (string) $response->headers->get('Content-Type'));

        $body = (string) $response->getContent();
        $data = json_decode($body, false, flags: \JSON_THROW_ON_ERROR);

        $validator = new Validator(new \JsonSchema\Constraints\Factory(self::openApiSchemas()));
        $validator->validate($data, (object) ['$ref' => self::OPENAPI_URI.'#/components/schemas/'.$schemaName], Constraint::CHECK_MODE_NORMAL);

        $errors = array_map(static fn (array $e): string => \sprintf('[%s] %s', $e['property'], $e['message']), $validator->getErrors());
        self::assertTrue($validator->isValid(), "Response does not match schema {$schemaName}:\n".implode("\n", $errors)."\n\n".$body);

        /** @var array<string, mixed> */
        return json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
    }

    private static function openApiSchemas(): SchemaStorage
    {
        if (null === self::$openApiSchemas) {
            $document = json_decode(
                json_encode(Yaml::parseFile(\dirname(__DIR__, 2).'/openapi/v1.yaml'), \JSON_THROW_ON_ERROR),
                false,
                flags: \JSON_THROW_ON_ERROR,
            );
            self::$openApiSchemas = new SchemaStorage();
            self::$openApiSchemas->addSchema(self::OPENAPI_URI, $document);
        }

        return self::$openApiSchemas;
    }
}
