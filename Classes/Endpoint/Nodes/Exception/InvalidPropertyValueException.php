<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Exception;

/**
 * A property value NodePropertyValueConverter can't convert: an internal property of Neos (_hidden), a date that isn't one, an
 * asset that doesn't exist. Whether a property is declared and its value fits the type the content repository checks.
 * The message is for the caller of the API
 */
final class InvalidPropertyValueException extends \DomainException
{
}
