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
use function Sodium\add;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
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
    public const string KEY_BROADCAST = 'broadcast';
    public const string KEY_BENCHMARKING = 'benchmarking';
    public const string KEY_MULTICAST = 'multicast';
    public const string KEY_PUBLIC = 'public';

    public function __construct(
        private bool $allowLinkLocal=true,
        private bool $allowLoopback=true,
        private bool $allowPrivate=true,
        private bool $allowPublic=true,
        private bool $allowBroadcast=true,
        private bool $allowReserved=true,
        private bool $allowNat=true,
        private bool $allowDocumentation=true,
        private bool $allowMulticast=true,
        private bool $allowBenchMarking=true,
    )
    {

    }

    protected function validateThis(mixed $value, string $path): array
    {
        //run an initial attempt at filtration
        if(filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)===false) {
            return [
                self::violation(
                    "malformed IPv4 address does not convert to an integer",
                    $path,
                    self::KEY_INVALID_FORMAT
                )
            ];
        }

        foreach ($this->rangeTable() as $item /** @var $item array{'key':string,'prefix':int,'network':string} */) {

            if($this->rangeCheck($value,$item['prefix'],$item['network'])){
                return $this->isAllowed($item['key']) ? [] :[
                    self::violation(
                        "ipv4 falls into a disallowed range",
                        $path,
                        $item['key']
                    )
                ];
            }
        }

        return $this->allowPublic ? [] :[
            self::violation(
                "public address not allowed",
                $path,
                self::KEY_PUBLIC,
            )
        ];
    }
    private function rangeCheck($ip, $prefix, $network):bool
    {
        $mask = (0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF;
        return (ip2long($ip) & $mask) === (ip2long($network) & $mask);
    }
    private function rangeTable():array
    {
        return [
            [
                'key'=>self::KEY_PRIVATE,
                'prefix'=>8,
                'network'=>'10.0.0.0',
            ],
            [
                'key'=>self::KEY_PRIVATE,
                'prefix'=>12,
                'network'=>'172.16.0.0',
            ],
            [
                'key'=>self::KEY_PRIVATE,
                'prefix'=>16,
                'network'=>'192.168.0.0',
            ],
            [
                'key'=>self::KEY_NAT,
                'prefix'=>10,
                'network'=>'100.64.0.0',
            ],
            [
                'key'=>self::KEY_LOOPBACK,
                'prefix'=>8,
                'network'=>'127.0.0.0',
            ],
            [
                'key'=>self::KEY_LINKLOCAL,
                'prefix'=>16,
                'network'=>'169.254.0.0',
            ],
            [
                'key'=>self::KEY_DOCUMENTATION,
                'prefix'=>24,
                'network'=>'192.0.2.0',
            ],
            [
                'key'=>self::KEY_DOCUMENTATION,
                'prefix'=>24,
                'network'=>'198.51.100.0',
            ],
            [
                'key'=>self::KEY_DOCUMENTATION,
                'prefix'=>24,
                'network'=>'203.0.113.0',
            ],
            [
                'key'=>self::KEY_BENCHMARKING,
                'prefix'=>15,
                'network'=>'198.18.0.0',
            ],
            [
                'key'=>self::KEY_MULTICAST,
                'prefix'=>4,
                'network'=>'224.0.0.0',
            ],
            [
                'key'=>self::KEY_RESERVED,
                'prefix'=>8,
                'network'=>'0.0.0.0',
            ],
            [
                'key'=>self::KEY_BROADCAST,
                'prefix'=>32,
                'network'=>'255.255.255.255',
            ],
            [
                'key'=>self::KEY_RESERVED,
                'prefix'=>4,
                'network'=>'240.0.0.0',
            ]

        ];
    }
    private function isAllowed(string $key):bool
    {
        return match ($key){
            self::KEY_BENCHMARKING => $this->allowBenchMarking,
            self::KEY_BROADCAST => $this->allowBroadcast,
            self::KEY_LINKLOCAL => $this->allowLinkLocal,
            self::KEY_PRIVATE => $this->allowPrivate,
            self::KEY_DOCUMENTATION => $this->allowDocumentation,
            self::KEY_MULTICAST => $this->allowMulticast,
            self::KEY_PUBLIC => $this->allowPublic,
            self::KEY_RESERVED => $this->allowReserved,
            self::KEY_NAT => $this->allowNat,
            self::KEY_LOOPBACK => $this->allowLoopback
        };
    }

}