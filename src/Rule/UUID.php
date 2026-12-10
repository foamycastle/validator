<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   23:38
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\Exception\InvalidUUIDVariant;
use Foamycastle\Validator\Exception\InvalidUUIDVersion;
use Foamycastle\Validator\StringRule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class UUID extends StringRule
{
    public const string KEY='uuid';
    public const string INVALID_CHARS='invalid_chars';
    public const string SEGMENTATION='segmentation';
    public const string INVALID_TYPE='invalid_type';
    public const string REG_EXPR_FAILED='reg_expr_failed';
    public const string VERSION_MISMATCH='version_mismatch';
    public const string VARIANT_MISMATCH='variant_mismatch';

    public const int VARIANT_NCS = 0x0;
    public const int VARIANT_RFC = 0x1;
    public const int VARIANT_MICROSOFT = 0x2;
    public const int VARIANT_RESERVED = 0x3;

    private ?int $hexVersion;
    private ?int $variant;

    /**
     * @param int|string|null $version
     * @param int<self::VARIANT_*>|null $variant
     * @throws InvalidUUIDVariant
     * @throws InvalidUUIDVersion
     */
    public function __construct(
        int|string|null $version=null,
        ?int $variant=null
    )
    {
        if($version!==null)
        {
            if(is_string($version)){
                if(strlen($version)!=1 || stripos('0123456789abcdef', $version) === false){
                    throw new InvalidUUIDVersion;
                }

                $this->hexVersion=hexdec($version);
            }else{
                $this->hexVersion=$version;
            }
            if($this->hexVersion<0 || $this->hexVersion>15){
                throw new InvalidUUIDVersion;
            }
        }else{
            $this->hexVersion=null;
        }
        if (
            $variant !== null &&
            !in_array($variant, [self::VARIANT_NCS, self::VARIANT_RFC, self::VARIANT_MICROSOFT], true)
        ){
            throw new InvalidUUIDVariant;
        }else{
            $this->variant=$variant;
        }
    }

    /**
     * @inheritDoc
     */
    public function validateThis(string $value, string $path): array
    {
        //hex check
        if(($result=preg_match('/^([a-f0-9]{8})(-?)([a-f0-9]{4})\2([a-f0-9]{4})\2([a-f0-9]{4})\2([a-f0-9]{12})\z/i',$value,$matches))==1){

            //if version check is active
            if($this->hexVersion!==null){

                //extract version byte
                $versionChar = hexdec(substr($matches[4],0,1));

                if($versionChar!==$this->hexVersion){
                    return [
                        self::violation("UUID Version Mismatch",$path,self::VERSION_MISMATCH,
                            ['expected'=>$this->hexVersion,'actual'=>$versionChar]
                        )
                    ];
                }
            }

            //if variant check is active
            if($this->variant!==null){

                //extract variant bits
                $expectedVariant = hexdec($matches[5][0]);

                //test against specified variant
                $actual = match (true) {
                    $expectedVariant < 0x8 => self::VARIANT_NCS,
                    $expectedVariant < 0xC => self::VARIANT_RFC,
                    $expectedVariant < 0xE => self::VARIANT_MICROSOFT,
                    default      => self::VARIANT_RESERVED,
                };
                if ($actual !== $this->variant) {
                    return [
                        self::violation("Variant mismatch",$path,self::VARIANT_MISMATCH,
                        ['expected'=>$this->variant,'actual'=>$actual]
                        )
                    ];
                }

            }

        }elseif($result===false) {
            //preg_match error
            return [self::violation("regular expression failed",$path,self::REG_EXPR_FAILED,['preg_error'=>preg_last_error_msg()])];
        }else{
            $code = preg_match('/[^0-9a-f-]/i', $value) ? self::INVALID_CHARS : self::SEGMENTATION;
            return [self::violation('UUID Invalid Format', $path, $code)];
        }
        //validation passes
        return [];
    }
}