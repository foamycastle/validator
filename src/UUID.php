<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   23:38
*/


namespace Foamycastle\Validator;

use Attribute;
use Error;
use Foamycastle\Validator\Exception\InvalidUUIDVariant;
use Foamycastle\Validator\Exception\InvalidUUIDVersion;
use Stringable;
use Throwable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
class UUID implements Rule
{
    private const array VERSION_CHARS=[0,1,2,3,4,5,6,7,8,9,'a','b','c','d','e','f'];
    private const array HYPHENATED=[0,0,8,9,14,19,24];
    private const array NON_HYPHENATED=[0,0,8,8,12,16,20];
    public const string KEY='uuid';
    public const string KEY_INVALID_CHARS=self::KEY.'_invalid_chars';
    public const string KEY_SEGMENTATION=self::KEY.'_segmentation';
    public const string KEY_INVALID_TYPE=self::KEY.'_invalid_type';
    public const string KEY_EXTRACT_FAILED=self::KEY.'_extraction_failed';
    public const string KEY_REG_EXPR_FAILED=self::KEY.'_reg_expr_failed';
    public const string KEY_VERSION_MISMATCH=self::KEY.'_version_mismatch';
    public const string KEY_VARIANT_MISMATCH=self::KEY.'_variant_mismatch';

    public const int VARIANT_NCS = 0x0;
    public const int VARIANT_RFC = 0x1;
    public const int VARIANT_MICROSOFT = 0x2;
    public const int VARIANT_RESERVED = 0x3;


    /**
     * @param int|string|null $version
     * @param int<self::VARIANT_*>|null $variant
     * @throws InvalidUUIDVariant
     * @throws InvalidUUIDVersion
     */
    public function __construct(
        private int|string|null $version=null,
        private ?int $variant=null
    )
    {
        if($version!==null)
        {
            if(is_string($version)){
                if(strlen($version)!=1 || stripos('0123456789abcdef', $version) === false){
                    throw new InvalidUUIDVersion;
                }

                $this->version=hexdec($version);
            }
            if($this->version<0 || $this->version>15){
                throw new InvalidUUIDVersion;
            }
        }
        if (
            $variant !== null &&
            !in_array($variant, [self::VARIANT_NCS, self::VARIANT_RFC, self::VARIANT_MICROSOFT], true)
        ){
            throw new InvalidUUIDVariant;
        }
    }

    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        //let null values pass
        if($value===null) return [];

        //reject non-strings objects that don't implement Stringable
        if(!is_string($value) && !($value instanceof Stringable)) {
            return [new Violation("UUID must be a string or Stringable",$path,self::KEY_INVALID_TYPE,['type'=>get_debug_type($value)])];
        }

        //attempt to extract the string from a Stringable Object. Reject if it throws
        try{
            $value=(string)$value;
        }catch(Throwable | Error){
            return [new Violation("String extraction failed",$path,self::KEY_EXTRACT_FAILED,['class'=>get_debug_type($value)])];
        }

        //hex check
        if(($result=preg_match('/^([a-f0-9]{8})(-?)([a-f0-9]{4})\2([a-f0-9]{4})\2([a-f0-9]{4})\2([a-f0-9]{12})\z/i',$value,$matches))==1){

            //if version check is active
            if($this->version!==null){

                //extract version byte
                $versionChar = hexdec(substr($matches[4],0,1));

                if($versionChar!==$this->version){
                    return [
                        new Violation("UUID Version Mismatch",$path,self::KEY_VERSION_MISMATCH,
                            ['expected'=>$this->version,'actual'=>$versionChar]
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
                        new Violation("Variant mismatch",$path,self::KEY_VARIANT_MISMATCH,
                        ['expected'=>$this->variant,'actual'=>$actual]
                        )
                    ];
                }

            }

        }elseif($result===false) {
            //preg_match error
            return [new Violation("regular expression failed",$path,self::KEY_REG_EXPR_FAILED,['preg_error'=>preg_last_error_msg()])];
        }else{
            $code = preg_match('/[^0-9a-f-]/i', $value) ? self::KEY_INVALID_CHARS : self::KEY_SEGMENTATION;
            return [new Violation('UUID Invalid Format', $path, $code)];
        }
        //validation passes
        return [];
    }
}