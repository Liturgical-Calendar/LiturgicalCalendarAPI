<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;
use Swaggest\JsonSchema\Schema;
use LiturgicalCalendar\Api\Router;

/**
 * Every request-body example that openapi.json offers on a `/data` write operation validates against the schema that
 * operation declares, so the API never refuses its own documented payloads.
 */
#[Group('Schemas')]
class OpenApiDataRequestExamplesTest extends TestCase
{
    private const SCHEMAS_PATH = __DIR__ . '/../../jsondata/schemas/';

    public function testEveryDataWriteExampleValidatesAgainstItsSchema(): void
    {
        Router::getApiPaths();
        $openapi = json_decode((string) file_get_contents(self::SCHEMAS_PATH . 'openapi.json'), false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $openapi);

        // Each (schema, example) pair once, however many paths offer it.
        $examples = [];
        foreach (get_object_vars($openapi->paths) as $path => $operations) {
            if (!str_starts_with($path, '/data')) {
                continue;
            }
            foreach (get_object_vars($operations) as $operation) {
                $content = $operation->requestBody->content->{'application/json'} ?? null;
                $ref     = $content->schema->{'$ref'} ?? '';
                if (!is_string($ref) || !str_starts_with($ref, './')) {
                    continue;
                }
                foreach (get_object_vars($content->examples ?? new \stdClass()) as $name => $example) {
                    if (isset($example->{'$ref'})) {
                        $name    = basename($example->{'$ref'});
                        $example = $openapi->components->examples->{$name};
                    }
                    $examples[substr($ref, 2) . ' ' . $name] = [substr($ref, 2), $example->value];
                }
            }
        }

        $this->assertGreaterThanOrEqual(6, count($examples), 'Far fewer /data write examples than expected were found');

        $invalid = [];
        foreach ($examples as $label => [$schemaFile, $value]) {
            try {
                Schema::import(self::SCHEMAS_PATH . $schemaFile)->in($value);
            } catch (\Exception $e) {
                preg_match_all('/Required property missing: \w+/', $e->getMessage(), $matches);
                $invalid[$label] = implode(', ', array_unique($matches[0])) ?: substr($e->getMessage(), 0, 300);
            }
        }

        $this->assertSame([], $invalid, 'openapi.json examples that fail their own schema');
    }
}
