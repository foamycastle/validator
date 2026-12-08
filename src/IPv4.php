<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   10:25
*/


namespace Foamycastle\Validator;

use Attribute;
use Stringable;
use Throwable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final readonly class IPv4 extends StringRule
{

    public const string KEY = 'ipv4';
    public const string KEY_INVALID_FORMAT = 'invalid_format';
    public const string KEY_LOOPBACK = 'loopback';
    public const string KEY_PRIVATE = 'private';
    public const string KEY_LINKLOCAL = 'link_local';
    public const string KEY_RESERVED = 'reserved';
    public const string KEY_NAT = 'nat';
    public const string KEY_DOCUMENTATION = 'documentation';
    public const string KEY_MULTICAST = 'multicast';
    public const string KEY_PUBLIC = 'public';

    protected function validateThis(mixed $value, string $path): array
    {

    }


}