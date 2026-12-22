<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Schema;

/**
 * The OpenAPI description of the `/calendar` XML response, generated from `LiturgicalCalendar.xsd` (#1200).
 *
 * The XSD is what the XML output is validated against, so it is the authority; the OpenAPI component used to be written
 * by hand and fell behind it (a different root element, event keys as attributes, a dozen elements missing). This class
 * derives the component instead, and a test holds `openapi.json` to it. Descriptions come from `LitCal.json`, whose
 * properties are the same values under snake_case names, so the two documents describe a field in the same words.
 *
 * OpenAPI cannot describe an element that has both attributes and text. Such an element (a color, a message) is an
 * object whose attributes are its properties, and its text is described under `x-xml-text`. The elements of an
 * `xs:sequence` must appear in the order `x-xml-order` lists; those of an `xs:all`, in any order.
 *
 * Regenerate with `php scripts/generate-openapi-xml.php --write`.
 */
final class LitCalXmlSchema
{
    private const XS = 'http://www.w3.org/2001/XMLSchema';

    private const XSI = 'http://www.w3.org/2001/XMLSchema-instance';

    /** XML element names whose LitCal.json property is not their snake_case form. */
    private const JSON_NAMES = ['LitCal' => 'litcal'];

    /** How a nillable element tells null from an empty string in the XML document. */
    private const NIL_NOTE = 'In XML, null is an empty element with the attribute xsi:nil="true"; an empty string is an empty element without it.';

    private \DOMXPath $xpath;

    /** @var array<string, \DOMElement> named complex and simple types, by local name */
    private array $types = [];

    /** @var array<string, array<string, string>> descriptions by context, then by snake_case property name */
    private array $descriptions;

    /**
     * @param array<string, array<string, string>> $descriptions
     */
    private function __construct(\DOMDocument $xsd, array $descriptions)
    {
        $this->xpath = new \DOMXPath($xsd);
        $this->xpath->registerNamespace('xs', self::XS);
        foreach ($this->nodes('/xs:schema/xs:complexType | /xs:schema/xs:simpleType') as $type) {
            $this->types[$type->getAttribute('name')] = $type;
        }
        $this->descriptions = $descriptions;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromFiles(string $xsdPath, string $litCalJsonPath): array
    {
        $xsd = new \DOMDocument();
        $raw = file_get_contents($xsdPath);
        if (false === $raw || false === $xsd->loadXML($raw)) {
            throw new \RuntimeException('Cannot read ' . $xsdPath);
        }
        $json = file_get_contents($litCalJsonPath);
        if (false === $json) {
            throw new \RuntimeException('Cannot read ' . $litCalJsonPath);
        }
        $litCal = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($litCal)) {
            throw new \RuntimeException($litCalJsonPath . ' is not a JSON object');
        }
        $commonDefJson = file_get_contents(dirname($litCalJsonPath) . '/CommonDef.json');
        $commonDef     = false === $commonDefJson ? [] : json_decode($commonDefJson, true, 512, JSON_THROW_ON_ERROR);
        $definitions   = is_array($commonDef) && is_array($commonDef['definitions'] ?? null) ? $commonDef['definitions'] : [];
        return ( new self($xsd, self::descriptionsFrom($litCal, $definitions)) )->root();
    }

    /**
     * The descriptions LitCal.json gives each property, grouped by the XML element whose children they describe.
     *
     * A property that only refers to a CommonDef.json definition takes that definition's description.
     *
     * @param array<mixed> $litCal
     * @param array<mixed> $commonDefinitions
     * @return array<string, array<string, string>>
     */
    private static function descriptionsFrom(array $litCal, array $commonDefinitions): array
    {
        $describe    = static function (array $property) use ($commonDefinitions): ?string {
            if (is_string($property['description'] ?? null)) {
                return $property['description'];
            }
            $ref = $property['$ref'] ?? null;
            if (is_string($ref) && 1 === preg_match('~^\./CommonDef\.json#/definitions/([^/]+)$~', $ref, $m)) {
                $definition = $commonDefinitions[$m[1]] ?? null;
                return is_array($definition) && is_string($definition['description'] ?? null) ? $definition['description'] : null;
            }
            return null;
        };
        $collect     = static function (mixed ...$schemas) use ($describe): array {
            $found = [];
            foreach ($schemas as $schema) {
                if (!is_array($schema) || !is_array($schema['properties'] ?? null)) {
                    continue;
                }
                foreach ($schema['properties'] as $name => $property) {
                    if (!is_string($name) || !is_array($property) || isset($found[$name])) {
                        continue;
                    }
                    $description = $describe($property);
                    if (null !== $description) {
                        $found[$name] = $description;
                    }
                }
            }
            return $found;
        };
        $definitions = is_array($litCal['definitions'] ?? null) ? $litCal['definitions'] : [];
        $properties  = is_array($litCal['properties'] ?? null) ? $litCal['properties'] : [];
        return [
            'LiturgicalCalendar' => $collect($litCal),
            'LitCalEvent'        => $collect($definitions['LiturgicalEvent'] ?? null, $definitions['LiturgicalEventVigil'] ?? null),
            'Settings'           => $collect(
                $definitions['DiocesanGroupSettings'] ?? null,
                $definitions['DiocesanCalendarSettings'] ?? null,
                $definitions['NationalCalendarSettings'] ?? null,
                $definitions['GeneralRomanCalendarSettings'] ?? null
            ),
            'Metadata'           => $collect($properties['metadata'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function root(): array
    {
        $root = $this->nodes('/xs:schema/xs:element')[0] ?? null;
        if (null === $root) {
            throw new \RuntimeException('The XSD declares no root element');
        }
        $schema = $this->elementSchema($root, '');
        // The root names the schema it follows, as CalendarHandler writes it: the namespace, then the XSD's URL
        $schema['properties'] = ( is_array($schema['properties'] ?? null) ? $schema['properties'] : [] ) + [
            'schemaLocation' => [
                'type' => 'string',
                'xml'  => ['name' => 'schemaLocation', 'prefix' => 'xsi', 'namespace' => self::XSI, 'attribute' => true],
            ],
        ];
        $schema['xml']        = [
            'name'      => $root->getAttribute('name'),
            'namespace' => (string) $root->ownerDocument?->documentElement?->getAttribute('targetNamespace'),
        ];
        return $schema;
    }

    /**
     * The schema of one element's content, without its occurrence (see {@see self::childProperty()}). The element takes
     * its description from its parent's part of LitCal.json; its own children look in the part named after it.
     *
     * @return array<string, mixed>
     */
    private function elementSchema(\DOMElement $element, string $parent): array
    {
        $name    = $element->getAttribute('name');
        $context = isset($this->descriptions[$name]) ? $name : $parent;
        if ($element->hasAttribute('type')) {
            $schema = $this->typeSchema($element->getAttribute('type'), $context);
        } elseif (null !== ( $complex = $this->child($element, 'complexType') )) {
            $schema = $this->complexSchema($complex, $context);
        } elseif (null !== ( $simple = $this->child($element, 'simpleType') )) {
            $schema = $this->simpleSchema($simple);
        } else {
            $schema = ['type' => 'string'];
        }
        $description = $this->descriptions[$parent][self::JSON_NAMES[$name] ?? self::snakeCase($name)] ?? null;
        if (null !== $description) {
            $schema = ['description' => $description] + $schema;
        }
        if ('true' === $element->getAttribute('nillable') && is_string($schema['type'] ?? null)) {
            $schema['type'] = [$schema['type'], 'null'];
            // How the two are told apart in the document: Utilities::convertArray2XML() writes null as xsi:nil
            $schema['description'] = ltrim(( is_string($description) ? $description : '' ) . ' ' . self::NIL_NOTE);
        }
        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function typeSchema(string $qualified, string $context): array
    {
        [$prefix, $local] = str_contains($qualified, ':') ? explode(':', $qualified, 2) : ['', $qualified];
        if ('xs' === $prefix) {
            return self::builtin($local);
        }
        $type = $this->types[$local] ?? throw new \RuntimeException('Unknown type ' . $qualified);
        if ('simpleType' === $type->localName) {
            return $this->simpleSchema($type);
        }
        if ('true' === $type->getAttribute('abstract')) {
            return $this->abstractSchema($local, $context);
        }
        return $this->complexSchema($type, $context);
    }

    /**
     * An abstract type stands for whichever type extends it, named by its fixed attribute.
     *
     * @return array<string, mixed>
     */
    private function abstractSchema(string $local, string $context): array
    {
        $variants = [];
        foreach ($this->types as $type) {
            $extension = $this->nodes('xs:complexContent/xs:extension', $type)[0] ?? null;
            if (null !== $extension && self::localName($extension->getAttribute('base')) === $local) {
                $variants[] = $this->complexSchema($type, $context);
            }
        }
        return ['oneOf' => $variants];
    }

    /**
     * @return array<string, mixed>
     */
    private function complexSchema(\DOMElement $type, string $context): array
    {
        $simple = $this->nodes('xs:simpleContent/xs:extension', $type)[0] ?? null;
        if (null !== $simple) {
            $schema               = $this->objectSchema(...$this->attributes($simple));
            $schema['x-xml-text'] = $this->typeSchema($simple->getAttribute('base'), $context);
            return $schema;
        }
        $content                 = $this->nodes('xs:complexContent/xs:extension', $type)[0] ?? $type;
        [$properties, $required] = $this->attributes($content);
        $any                     = false;
        $order                   = [];
        foreach ($this->nodes('xs:sequence | xs:all', $content) as $group) {
            $names = [];
            foreach ($this->nodes('xs:element', $group) as $child) {
                [$name, $property, $isRequired] = $this->childProperty($child, $context);
                $properties[$name]              = $property;
                $names[]                        = $name;
                if ($isRequired) {
                    $required[] = $name;
                }
            }
            // Object properties have no order: the order an xs:sequence requires of its elements is kept apart
            if ('sequence' === $group->localName) {
                $order = [...$order, ...$names];
            }
            $any = $any || $this->nodes('xs:any', $group) !== [];
        }
        // Utilities::convertArray2XML() names the type of every readings element, the abstract Readings and the nested
        // Night, Dawn, Day, Evening and Schema* alike: xsi:type="cl:ReadingsFestiveType"
        $extension = $this->nodes('xs:complexContent/xs:extension', $type)[0] ?? null;
        if ($type->hasAttribute('name') && null !== $extension && self::localName($extension->getAttribute('base')) === 'ReadingsType') {
            $properties['type'] = [
                'type'  => 'string',
                'const' => 'cl:' . $type->getAttribute('name'),
                'xml'   => ['name' => 'type', 'prefix' => 'xsi', 'namespace' => self::XSI, 'attribute' => true],
            ];
        }
        $schema = $this->objectSchema($properties, $required);
        if (count($order) > 1) {
            $schema['x-xml-order'] = $order;
        }
        if ($any) {
            $schema['additionalProperties'] = true;
        }
        // A mixed type with no child elements carries its value as text: the Common whose readings are used
        // (ReadingsCommonsType). A mixed type with child elements carries none.
        if ('true' === $type->getAttribute('mixed') && $this->nodes('xs:sequence/xs:element | xs:all/xs:element', $content) === []) {
            $schema['x-xml-text'] = ['type' => 'string'];
        }
        return $schema;
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string> $required
     * @return array<string, mixed>
     */
    private function objectSchema(array $properties, array $required): array
    {
        $schema = ['type' => 'object'];
        if ($properties !== []) {
            $schema['properties'] = $properties;
        }
        if ($required !== []) {
            $schema['required'] = $required;
        }
        // An XSD type admits only what it declares; a wildcard (xs:any) opens it again, in complexSchema()
        $schema['additionalProperties'] = false;
        return $schema;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>, 2: bool}
     */
    private function childProperty(\DOMElement $child, string $context): array
    {
        $name     = $child->getAttribute('name');
        $schema   = $this->elementSchema($child, $context);
        $min      = $child->hasAttribute('minOccurs') ? (int) $child->getAttribute('minOccurs') : 1;
        $max      = $child->hasAttribute('maxOccurs') ? $child->getAttribute('maxOccurs') : '1';
        $required = $min > 0;
        if ('1' !== $max) {
            $array = ['type' => 'array', 'items' => $schema + ['xml' => ['name' => $name]]];
            if ($min > 0) {
                $array['minItems'] = $min;
            }
            if ('unbounded' !== $max) {
                $array['maxItems'] = (int) $max;
            }
            if (isset($schema['description'])) {
                $array = ['description' => $schema['description']] + $array;
                unset($array['items']['description']);
            }
            $schema = $array;
        }
        return [$name, $schema, $required];
    }

    /**
     * The attributes declared on a type, as properties.
     *
     * @return array{0: array<string, array<string, mixed>>, 1: list<string>}
     */
    private function attributes(\DOMElement $owner): array
    {
        $properties = [];
        $required   = [];
        foreach ($this->nodes('xs:attribute', $owner) as $attribute) {
            $name     = $attribute->getAttribute('name');
            $property = $this->typeSchema($attribute->getAttribute('type'), '');
            if ($attribute->hasAttribute('fixed')) {
                $property['const'] = $attribute->getAttribute('fixed');
            }
            $property['xml']   = ['attribute' => true];
            $properties[$name] = $property;
            if ('required' === $attribute->getAttribute('use')) {
                $required[] = $name;
            }
        }
        return [$properties, $required];
    }

    /**
     * @return array<string, mixed>
     */
    private function simpleSchema(\DOMElement $simple): array
    {
        $restriction = $this->child($simple, 'restriction');
        if (null === $restriction) {
            return ['type' => 'string'];
        }
        $schema  = $this->typeSchema($restriction->getAttribute('base'), '');
        $integer = 'integer' === ( $schema['type'] ?? null );
        $values  = array_map(
            static fn (\DOMElement $e): int|string => $integer ? (int) $e->getAttribute('value') : $e->getAttribute('value'),
            $this->nodes('xs:enumeration', $restriction)
        );
        if ($values !== []) {
            unset($schema['minimum'], $schema['maximum']);
            $schema['enum'] = $values;
        }
        foreach (['minInclusive' => 'minimum', 'maxInclusive' => 'maximum'] as $facet => $keyword) {
            $bound = $this->child($restriction, $facet);
            if (null !== $bound) {
                $schema[$keyword] = (int) $bound->getAttribute('value');
            }
        }
        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function builtin(string $type): array
    {
        return match ($type) {
            'dateTime'        => ['type' => 'string', 'format' => 'date-time'],
            'anyURI'          => ['type' => 'string', 'format' => 'uri'],
            'boolean'         => ['type' => 'boolean'],
            'float', 'double' => ['type' => 'number'],
            'integer', 'long' => ['type' => 'integer'],
            'positiveInteger' => ['type' => 'integer', 'minimum' => 1],
            'byte'            => ['type' => 'integer', 'minimum' => -128, 'maximum' => 127],
            'short'           => ['type' => 'integer', 'minimum' => -32768, 'maximum' => 32767],
            'unsignedShort'   => ['type' => 'integer', 'minimum' => 0, 'maximum' => 65535],
            default           => ['type' => 'string'],
        };
    }

    private static function snakeCase(string $name): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $name));
    }

    private static function localName(string $qualified): string
    {
        $colon = strpos($qualified, ':');
        return false === $colon ? $qualified : substr($qualified, $colon + 1);
    }

    private function child(\DOMElement $parent, string $localName): ?\DOMElement
    {
        return $this->nodes('xs:' . $localName, $parent)[0] ?? null;
    }

    /**
     * @return list<\DOMElement>
     */
    private function nodes(string $expression, ?\DOMNode $context = null): array
    {
        $found = $this->xpath->query($expression, $context);
        if (false === $found) {
            throw new \RuntimeException('Bad XPath ' . $expression);
        }
        $elements = [];
        foreach ($found as $node) {
            if ($node instanceof \DOMElement) {
                $elements[] = $node;
            }
        }
        return $elements;
    }
}
