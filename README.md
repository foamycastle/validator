# foamycastle/validator

A PHP 8.4 library for validating data: single values, arrays and objects.

It only **checks** data and reports what's wrong. It never converts, trims or fixes anything. Every failure is reported as a `Violation` with a stable, machine-readable **code** (like `email_malformed`) and a **path** saying where it happened (like `customer.address.zip`).

There are two ways to declare rules, and they use the same rule classes:

- **Attributes** on the properties of a class, checked with `Validator::validate($object)`.
- **A fluent chain**, for single values: `Rules::create()->required()->email()->check($value)`.

## Requirements

- PHP 8.4 or later
- The `mbstring` extension

## Installation

Add the GitHub repository to your project's `composer.json`, then require the package:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/foamycastle/validator" }
    ]
}
```

```bash
composer require foamycastle/validator:dev-master
```

## Quick start

```php
use Foamycastle\Validator\Rule\Email;
use Foamycastle\Validator\Rule\MinLength;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Validator;

final class Signup
{
    public function __construct(
        #[Required]
        #[Email]
        public ?string $email = null,

        #[Required]
        #[MinLength(8)]
        public ?string $password = null,
    ) {
    }
}

$result = Validator::validate(new Signup('not-an-email', 'short'));

$result->isValid();          // false
$result->codes();            // ['email_malformed', 'min_length_toofew_chars']
$result->forPath('email');   // [Violation { code: 'email_malformed', path: 'email', ... }]
```

## Reading the result

`Validator::validate()` and `Rules::check()` both return a `ValidationResult`:

| Member | Returns |
|---|---|
| `isValid()` | `true` when there are no violations |
| `violations` | every `Violation`, as a list |
| `codes()` | the code of every violation, in order |
| `forPath(string $path)` | the violations for exactly that path (`'address'` does not match `'address.zip'`) |

Each `Violation` is a read-only object with four public properties:

| Property | Example | Meaning |
|---|---|---|
| `code` | `'min_length_toofew_chars'` | Stable key for the failure. Match on this, not on the message. |
| `path` | `'customer.address.zip'` | Where the failure is. Property names, joined with dots; array keys are included. |
| `message` | `'Must be at least 8 characters.'` | A short description. Also what `(string) $violation` returns. |
| `params` | `['actual' => 5, 'expected' => 8]` | Measurements that explain the failure, such as lengths or a type name. |

**The submitted value never appears in a violation**, neither in the message nor in the params. Violations are often logged or sent back in API responses, and the value might be a password, an email address or an IP address.

## Validating objects with attributes

`Validator::validate(object $data)` checks every property of the object that has rule attributes:

- **All non-static properties count:** public, protected and private, constructor-promoted ones, private properties inherited from parent classes, and properties from traits.
- **A typed property that was never assigned counts as `null`.** `#[Required]` reports it, and other rules skip it.
- **Attributes that aren't rules are ignored**, and never instantiated.
- **Rules on a property run in the order they're written.** All of them run; one failing doesn't stop the others.
- **Paths are property names**, never class names.

One PHP rule to know about: **attributes are not inherited when a property is redeclared.** If a parent class has `#[Required] protected $name` and a child declares `protected $name` again, only the child's declaration counts.

### Nested objects: `#[Valid]`

Mark a property `#[Valid]` to validate the object it holds. Nested violations get the property's path as a prefix:

```php
use Foamycastle\Validator\Rule\Valid;

final class Address
{
    public function __construct(
        #[Required]
        public ?string $zip = null,
    ) {
    }
}

final class Customer
{
    public function __construct(
        #[Email]
        public ?string $email = null,

        #[Required]
        #[Valid]
        public ?Address $address = null,
    ) {
    }
}

Validator::validate(new Customer('a@b.co', new Address()))->codes();
// ['required_null'] at path 'address.zip'
```

- **`#[Valid]` on `null` checks nothing.** Add `#[Required]` if the object must be there.
- **The property's own rules run first**, so `#[Required] #[Valid]` reports a missing object.
- **Only properties marked `#[Valid]` are entered.** An object without it, like a `DateTimeImmutable`, is never walked into.
- **Cycles are safe.** An object is skipped only when it's already being validated further up, so `$a->next->next === $a` stops. An object used in two places, such as one address as both `billing` and `shipping`, is validated at both paths.

### Arrays of objects

`#[Valid]` on an array validates every object in it. The array key becomes part of the path:

```php
final class Order
{
    /** @param list<Address> $addresses */
    public function __construct(
        #[Valid]
        public array $addresses = [],
    ) {
    }
}

Validator::validate(new Order([new Address('12345'), new Address()]))->forPath('addresses.1.zip');
// [Violation { code: 'required_null', ... }]
```

Arrays inside arrays are followed the same way (`grid.0.1.zip`), string keys appear as they are (`addresses.home.zip`), and elements that aren't objects or arrays are ignored.

Only real arrays are walked. A generator or a collection object such as `ArrayObject` is treated as an object, so validation never consumes a generator.

### Arrays of plain values: `#[Each]`

`#[Each(...)]` runs its rules on every element of an array. PHP lets you write `new` inside attribute arguments:

```php
use Foamycastle\Validator\Rule\Each;

final class Newsletter
{
    public function __construct(
        #[Required]
        #[Each(new Required(), new Email())]
        public array $recipients = [],
    ) {
    }
}

Validator::validate(new Newsletter(['a@b.co', 'bad', null]))->codes();
// ['email_malformed', 'required_null'] at 'recipients.1' and 'recipients.2'
```

- **Element violations keep the inner rule's code**, so a bad address is `email_malformed` wherever it appears. `Each` only adds `each_invalid_type`, when the value isn't an array.
- **`null` and `[]` pass.** Use `#[Required]` on the property to require a non-empty array.
- **Inner arrays are given to the rules whole**, so `new Each(new MinLength(2))` measures each inner array. Nest `Each` to check the elements of inner arrays: `#[Each(new Each(new Email()))]` reports paths like `recipients.0.1`.
- For arrays of objects, use `#[Valid]` instead. `new Each(new Valid())` is a `TypeError`, because `Valid` isn't a rule.

## The fluent API: `Rules`

`Rules` builds a chain of the same rule objects, for checking single values without a class:

```php
use Foamycastle\Validator\Rules;

$result = Rules::create()
    ->required()
    ->email()
    ->check($input, 'email');

$result->isValid();
```

- **`check(mixed $value, string $path = '')`** returns a `ValidationResult`. The path is optional; pass a name so violations say which field they're about.
- **Rules run in the order they were added.**
- **Each method returns a new chain** and leaves the original unchanged, so a partly built chain can be reused and branched:

  ```php
  $base = Rules::create()->required();
  $email = $base->email();      // required + email
  $name = $base->minlength(2);  // required + minlength; $base is unchanged
  ```

- **A chain is itself a `Rule`.** You can pass it to `each()`, to `new Each(...)`, or into another chain with `rule()`:

  ```php
  Rules::create()
      ->required()
      ->maxlength(10)
      ->each(Rules::create()->required()->email())
      ->check($emails, 'emails');
  // rules before each() apply to the array; the ones inside apply to each element
  ```

- **Mistakes fail while the chain is built**, not when a value is checked: `minlength(0)`, `each()` with no rules, a misspelled option name, or an option of the wrong type (`ipv4(allowPrivate: 'no')` is a `TypeError`).

| Method | Same as |
|---|---|
| `required()` | `#[Required]` |
| `minlength(int $length, string $encoding = 'UTF-8')` | `#[MinLength(...)]` |
| `maxlength(int $length, string $encoding = 'UTF-8')` | `#[MaxLength(...)]` |
| `email(bool $allowUnicode = false)` | `#[Email(...)]` |
| `alphanumeric()` | `#[Alphanumeric]` |
| `numeric()` | `#[Numeric]` |
| `hexadecimal(bool $signed = false)` | `#[Hexadecimal(...)]` |
| `uuid(version: ..., variant: ...)` | `#[UUID(...)]` |
| `ipv4(allowPrivate: false, ...)` | `#[IPv4(...)]` |
| `password(minLength: 12, ...)` | `#[Password(...)]` |
| `username(separators: '_', ...)` | `#[Username(...)]` |
| `slug(separator: '_', ...)` | `#[Slug(...)]` |
| `regex(string $pattern, bool $match = true)` | `#[Regex(...)]` |
| `json(int $maxDepth = 2)` | `#[JSON(...)]` |
| `in(array $values)` | `#[In(...)]` |
| `range(int\|float\|null $min = null, int\|float\|null $max = null)` | `#[Range(...)]` |
| `integer()` | `#[Integer]` |
| `enum(string $enumClass)` | `#[Enum(...)]` |
| `each(Rule ...$rules)` | `#[Each(...)]` |
| `rule(Rule $rule)` | any rule object, including your own or another chain |

## Rule reference

Shared conventions:

- **`null` passes every rule except `Required`.** A rule only checks values that are present; whether a value must be present is `Required`'s job. So an optional field can still have, say, a minimum length.
- **Nothing is trimmed.** `' 42'` and `"a@b.co\n"` are checked exactly as given.
- **String rules accept strings and `Stringable` objects.** Any other type gets `<rule>_invalid_type`, with the type name in `params['type']`. A `__toString()` that throws gets `<rule>_extract_failed`, with the class in `params['class']`; the exception's message is never included. The string rules are `Alphanumeric`, `Email`, `Hexadecimal`, `IPv4`, `JSON`, `Numeric`, `Password`, `Regex`, `Slug`, `Username` and `UUID`.
- **Number rules accept ints, floats and plain decimal strings** such as `'42'`, `'-3'` and `'4.5'`. Strings are converted only for the check; your value isn't changed. Other strings (`' 5'`, `'+5'`, `'1e3'`, `'05'`, `'0x5'`) and other types get `<rule>_invalid_type`, `NAN` gets `<rule>_is_nan`, and `INF`/`-INF` get `<rule>_infinity`. The number rules are `Integer` and `Range`.
- **Every attribute is repeatable**, except `#[Valid]`.

| Rule | Checks | Codes |
|---|---|---|
| `Required` | The value is present: not `null`, not a blank string (whitespace only), not an empty array or `Countable`. `0`, `'0'` and `false` count as present. | `required_null`, `required_blank_string`, `required_empty_countable` |
| `MinLength(int $minLength, string $encoding = 'UTF-8')` | A string has at least that many characters (`mb_strlen` in the given encoding), or an array/`Countable` has at least that many elements. The minimum must be 1 or more. | `min_length_toofew_chars`, `min_length_toofew_elements`, `min_length_invalid_type` |
| `MaxLength(int $length, string $encoding = 'UTF-8')` | A string has at most that many characters, or an array/`Countable` at most that many elements. | `max_length_exceeded`, `max_length_invalid_type` |
| `Email(bool $allowUnicode = false)` | A single email address, using PHP's `FILTER_VALIDATE_EMAIL`. Unicode in the part before `@` only with `allowUnicode: true`; Unicode domains must be in punycode. IP-literal domains like `user@[127.0.0.1]` pass. | `email_blank`, `email_malformed` |
| `Alphanumeric` | Only letters, combining marks and decimal digits, in any script (`é`, `日本語` and `٣` pass; spaces, `-`, `_` and `.` don't). | `alphanumeric_blank`, `alphanumeric_not_alnum` |
| `Numeric` | PHP's `is_numeric()`: ints, floats and numeric strings such as `'-3.5'`, `'1e5'` and `' 42 '`. Floats pass as they are, including `INF` and `NAN`. | `numeric_fail_numeric` |
| `Hexadecimal(bool $signed = false)` | Only hex digits. Without a prefix, any length passes (for hashes and IDs). With a `0x`/`0X` prefix, the value must also fit in a PHP integer: unsigned up to `PHP_INT_MAX`, or with `signed: true`, any value of up to 16 digits (8 on 32-bit PHP), read as two's complement. | `hexadecimal_not_hex`, `hexadecimal_too_long` |
| `UUID(int\|string\|null $version = null, ?int $variant = null)` | A UUID, with or without hyphens (but not a mix). Optionally a specific version (`0`–`15`, or one hex digit such as `'a'`) and variant (`UUID::VARIANT_NCS`, `UUID::VARIANT_RFC` or `UUID::VARIANT_MICROSOFT`). | `uuid_invalid_chars`, `uuid_segmentation`, `uuid_version_mismatch`, `uuid_variant_mismatch` |
| `IPv4(...)` | A dotted-decimal IPv4 address, using PHP's `FILTER_VALIDATE_IP`: no leading zeros, shorthand, hex, whitespace, CIDR suffix or port. Optional range checks, below. | `ipv4_invalid_format`, plus one code per range |
| `Password(...)` | A length range and up to four character requirements, reporting every one that fails. See [Password](#password), below. | `password_too_short`, `password_too_long`, `password_no_lowercase`, `password_no_uppercase`, `password_no_digit`, `password_no_symbol`, `password_invalid_encoding` |
| `Username(...)` | A public username: ASCII letters, digits and a few separators, starting with a letter, not a reserved name. Reports every problem it finds. See [Username](#username), below. | `username_too_short`, `username_too_long`, `username_invalid_chars`, `username_invalid_start`, `username_invalid_end`, `username_consecutive_separators`, `username_reserved_name` |
| `Slug(...)` | A URL slug such as `my-first-post`: lowercase ASCII letters and digits in groups joined by one separator. Reports only the first problem it finds. See [Slug](#slug), below. | `slug_too_short`, `slug_too_long`, `slug_invalid_encoding`, `slug_invalid_chars`, `slug_invalid_start`, `slug_invalid_end`, `slug_consecutive_separators` |
| `Regex(string $pattern, bool $match = true)` | The value matches a PCRE pattern, using `preg_match()`. With `match: false`, the value must **not** match. See [Regex](#regex), below. | `regex_no_match`, `regex_match`, `regex_failure` |
| `JSON(int $maxDepth = 2)` | The string is well-formed JSON, using `json_validate()`, and isn't nested deeper than `maxDepth` allows. The default allows one level, such as `{"a":1}`. See [JSON](#json), below. | `json_invalid` |
| `In(array $values)` | The value is one of the listed values, compared strictly (`===`). Works with strings, numbers and enum cases. See [In](#in), below. | `in_not_allowed` |
| `Enum(string $enum)` | The value is one of a backed enum's values (`Status::tryFrom($value)` finds a case), or is already a case of that enum. Accepts int strings like `'1'` for int-backed enums. See [Enum](#enum), below. | `enum_invalid_value`, `enum_invalid_type`, `enum_extract_failed` |
| `Integer` | A whole number that fits in a PHP `int`: an int, or a string like `'42'`. Rejects fractions, whole floats such as `4.0`, and numbers too large for an `int`. See [Integer](#integer), below. | `integer_has_fraction`, `integer_is_float`, `integer_out_of_range`, `integer_invalid_type`, `integer_is_nan`, `integer_infinity` |
| `Range(int\|float\|null $min = null, int\|float\|null $max = null)` | A number is between the limits, both included; either limit may be left out. Accepts ints, floats and plain decimal strings like `'5.5'`. See [Range](#range), below. | `range_below`, `range_above`, `range_invalid_type`, `range_is_nan`, `range_infinity` |
| `Each(Rule ...$rules)` | Runs its rules on every element of an array. See [Arrays of plain values](#arrays-of-plain-values-each). | `each_invalid_type` |
| `Valid` | Not a rule: a marker telling the `Validator` to validate the object or array a property holds. See [Nested objects](#nested-objects-valid). | none |

### IPv4 ranges

Every flag defaults to `true` (allowed). Set one to `false` to reject that range:

```php
#[IPv4(allowPrivate: false, allowLoopback: false)]
public ?string $serverIp = null;
```

| Flag | Rejects | Code |
|---|---|---|
| `allowPrivate` | `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16` | `ipv4_private` |
| `allowNat` | `100.64.0.0/10` (carrier-grade NAT) | `ipv4_nat` |
| `allowLoopback` | `127.0.0.0/8` | `ipv4_loopback` |
| `allowLinkLocal` | `169.254.0.0/16` | `ipv4_link_local` |
| `allowDocumentation` | `192.0.2.0/24`, `198.51.100.0/24`, `203.0.113.0/24` | `ipv4_documentation` |
| `allowBenchMarking` | `198.18.0.0/15` | `ipv4_benchmarking` |
| `allowMulticast` | `224.0.0.0/4` | `ipv4_multicast` |
| `allowReserved` | `0.0.0.0/8`, `240.0.0.0/4` | `ipv4_reserved` |
| `allowBroadcast` | `255.255.255.255` | `ipv4_broadcast` |
| `allowPublic` | any address in none of the ranges above | `ipv4_public` |

For a "public addresses only" check, set every flag except `allowPublic` to `false`.

`192.0.0.0/24` (IETF protocol assignments) and `192.88.99.0/24` (the deprecated 6to4 relay) aren't in the range table yet, so they currently count as public.

### Password

`Password` checks a password against a length range and four character requirements. Unlike most rules, it reports **every** requirement that fails, not just the first, so a user can fix everything at once:

```php
#[Password]
public ?string $password = null;

// 'abc' gets: password_too_short, password_no_uppercase, password_no_digit, password_no_symbol
```

| Option | Default | Fails with |
|---|---|---|
| `minLength` | `8` | `password_too_short`, with `params: ['min' => 8]` |
| `maxLength` | `64` | `password_too_long`, with `params: ['max' => 64]` |
| `reqUpper` | `true` | `password_no_uppercase`: no uppercase letter (`\p{Lu}`, so `É` counts) |
| `reqLower` | `true` | `password_no_lowercase`: no lowercase letter (`\p{Ll}`, so `é` counts) |
| `reqNumber` | `true` | `password_no_digit`: no decimal digit, in any script (`\p{Nd}`, so `٣` counts) |
| `reqSymbol` | `true` | `password_no_symbol`: nothing that isn't a letter or a digit. A space or an emoji counts. |

```php
#[Password(minLength: 12, reqSymbol: false)]
public ?string $password = null;

// A length-only policy, as current guidance (NIST SP 800-63B) recommends:
#[Password(minLength: 12, maxLength: 128, reqUpper: false, reqLower: false, reqNumber: false, reqSymbol: false)]
public ?string $passphrase = null;
```

- **Length is counted in characters**, not bytes: `é` is one character. The rule always uses UTF-8, whatever `default_charset` or `mb_internal_encoding()` is set to.
- **A password that isn't valid UTF-8** gets a single `password_invalid_encoding` instead of failing every other check.
- **Violations never contain the password or its length.** The length violations only carry the limit (`['min' => 8]`), because a password's exact length makes it easier to guess.
- **Nothing is trimmed**, so spaces count, and passphrases work.
- **bcrypt only uses the first 72 bytes.** `password_hash()` with `PASSWORD_DEFAULT` silently ignores anything after that, and `maxLength` counts characters, not bytes: 64 three-byte characters are 192 bytes. If you hash with bcrypt, keep that in mind when choosing `maxLength`.
- **It only sees the password.** It can't check that a password doesn't contain the username, or that it isn't a known breached password.

### Username

`Username` checks a name that other people will see, such as a handle or a profile name. Where `Password` accepts any character and asks for certain kinds, `Username` is the opposite: it allows only a short list of characters and rejects everything else.

The reason is **lookalike characters**. If any Unicode letter were allowed, `pаypal` with a Cyrillic `а` would look exactly like `paypal` but be a different name, and anyone could pose as another user. Allowing only ASCII letters and digits rules that out.

A typical sign-up form:

```php
use Foamycastle\Validator\Rule\Password;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Username;

final class Registration
{
    public function __construct(
        #[Required]
        #[Username]
        public ?string $username = null,

        #[Required]
        #[Password(minLength: 12)]
        public ?string $password = null,
    ) {
    }
}

Validator::validate(new Registration('john__', 'correct horse battery staple 1A'))->codes();
// ['username_invalid_end', 'username_consecutive_separators']
```

With the defaults, `john`, `JohnDoe`, `john2` and `j.doe-x_y` pass. Every check that fails is reported, so `1_` gets `username_too_short`, `username_invalid_start` and `username_invalid_end` at once:

| Check | Fails with | Example |
|---|---|---|
| At least `minLength` characters | `username_too_short`, with `params: ['min' => 3]` | `jo` |
| At most `maxLength` characters | `username_too_long`, with `params: ['max' => 16]` | 17 characters |
| Only `A–Z`, `a–z`, `0–9` and the `separators` | `username_invalid_chars` | `john doe`, `jöhn`, `john@doe`, `"john\n"` |
| Starts with a letter (when `startWithAlpha` is on) | `username_invalid_start` | `1john`, `_john` |
| Doesn't end with a separator | `username_invalid_end` | `john_` |
| No two separators in a row | `username_consecutive_separators` | `john__doe`, `john.-doe` |
| Not a reserved name, ignoring case | `username_reserved_name` | `admin`, `Admin`, `ROOT` |

| Option | Default | Meaning |
|---|---|---|
| `minLength` | `3` | Shortest allowed name. Must be 1 or more. |
| `maxLength` | `16` | Longest allowed name. Must be at least `minLength`. |
| `separators` | `'-_.'` | Punctuation allowed between letters and digits. Only ASCII punctuation; `''` means letters and digits only. |
| `startWithAlpha` | `true` | Require a letter first. This also rules out all-digit names, which look like user IDs. |
| `reserved` | `admin`, `administrator`, `root`, `system`, `support`, `null`, `api`, `www` | Names nobody may take. Your list **replaces** the default, and is compared ignoring case. |

```php
// Letters, digits and underscores only, 4 to 20 characters, plus your own reserved names:
#[Username(minLength: 4, maxLength: 20, separators: '_', reserved: ['admin', 'root', 'moderator', 'staff'])]
public ?string $handle = null;
```

- **Only whole names are reserved.** `admin` is rejected, but `admin_2` and `rapid_fire` are fine. Matching reserved words anywhere inside a name would reject ordinary names like `ecosystem` (contains `system`) or `grassroots` (contains `root`).
- **The `reserved` list in an attribute must be written out** (`['admin', 'root']`), because attribute arguments have to be constant. To use a list from a file or a database, use the fluent API, where any array works: `Rules::create()->username(reserved: $names)`.
- **Nothing is trimmed or converted.** `' john'` fails because of the space; it isn't quietly turned into `john`.
- **It can't tell whether a name is taken.** That needs your database. If names may contain uppercase, make that check ignore case, or `John` and `john` can both register and look like the same person.

### Slug

`Slug` checks the part of a URL that names a page, such as `my-first-post` in `/blog/my-first-post`. Slugs end up in links that people copy, share and bookmark, so the rule accepts only characters that never need escaping and can't be confused with each other: lowercase ASCII letters, digits, and one separator between words.

A typical form for creating a blog post, where the author can edit the suggested slug:

```php
use Foamycastle\Validator\Rule\MaxLength;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Slug;

final class CreatePost
{
    public function __construct(
        #[Required]
        #[MaxLength(200)]
        public ?string $title = null,

        #[Required]
        #[Slug(maxLength: 80)]
        public ?string $slug = null,
    ) {
    }
}

Validator::validate(new CreatePost('My First Post', 'My-First-Post'))->codes();
// ['slug_invalid_chars']
```

With the defaults, `my-first-post`, `top-10-tips`, `2026` and `a` pass. The checks run in the order below, and **only the first one that fails is reported**, so `-My-Post` gets just `slug_invalid_start`:

| Check | Fails with | Example |
|---|---|---|
| Only ASCII characters | `slug_invalid_encoding`, with `params: ['encoding' => 'UTF-8']`, or `'indeterminate'` for bytes that aren't valid UTF-8 | `café`, `pаypal` (Cyrillic `а`), `"post\xff"` |
| Not empty | `slug_too_short`, with `params: ['min_bytes' => 1]` | `''` |
| At most `maxLength` bytes | `slug_too_long`, with `params: ['max_bytes' => 4096]` | 4097 bytes |
| At least `minLength` bytes | `slug_too_short`, with `params: ['min_bytes' => ...]` | `ab` with `minLength: 3` |
| Doesn't start with the separator | `slug_invalid_start` | `-post`, `-` |
| Doesn't end with the separator | `slug_invalid_end` | `post-` |
| Only `a–z`, `0–9` and the separator | `slug_invalid_chars` | `My-Post`, `my post`, `my_post`, `"post\n"` |
| No two separators in a row | `slug_consecutive_separators` | `my--post` |

| Option | Default | Meaning |
|---|---|---|
| `separator` | `'-'` | The one character allowed between words. Must be a single ASCII punctuation character. Choosing another one also rejects `-`. |
| `minLength` | `1` | Shortest allowed slug, in bytes. Must be 1 or more. |
| `maxLength` | `4096` | Longest allowed slug, in bytes. Can't be above `4096`, or below `minLength`. |

Because only ASCII passes, bytes and characters are the same thing here.

```php
// Underscores between words, 3 to 60 characters:
#[Slug(separator: '_', minLength: 3, maxLength: 60)]
public ?string $handle = null;
```

- **Uppercase is never allowed.** `My-Post` and `my-post` would otherwise be two different slugs that look the same, and on a case-insensitive database collation or file system they can clash. Lowercase the title when you build the slug.
- **It checks a slug, it doesn't make one.** Turning `"Café: Top 10!"` into `cafe-top-10` is up to your code; this rule tells you whether the result is acceptable.
- **Nothing is trimmed.** `' my-post'` and `"my-post\n"` fail; they aren't quietly cleaned up.
- **It can't tell whether a slug is taken.** That needs your database.
- **An empty string fails** with `slug_too_short`, even without `Required`. Use `null` for "no slug given".
- **In the fluent API:** `Rules::create()->slug(maxLength: 80)`. Pass options by name.

### Regex

`Regex` checks a string against a pattern of your own. Use it for formats specific to your application that no built-in rule covers: an order reference, a product code, a postal code, an invoice number.

With `match: false` it works the other way round, and rejects values that **do** match. That's useful for keeping something out of a free-text field, such as links in a display name.

```php
use Foamycastle\Validator\Rule\Regex;
use Foamycastle\Validator\Rule\Required;

final class Order
{
    public function __construct(
        // Two capital letters and six digits, such as AB123456:
        #[Required]
        #[Regex('/^[A-Z]{2}[0-9]{6}\z/')]
        public ?string $reference = null,

        // Anything except a link:
        #[Regex('~https?://~i', match: false)]
        public ?string $displayName = null,
    ) {
    }
}

Validator::validate(new Order('ab123456', 'See https://example.com'))->codes();
// ['regex_no_match', 'regex_match']
```

| Result | Code |
|---|---|
| The value doesn't match, and `match` is `true` | `regex_no_match` |
| The value matches, and `match` is `false` | `regex_match` |
| PHP couldn't run the pattern on this value (see below) | `regex_failure`, with PHP's reason in `params: ['regex_message' => ...]` |

- **The pattern needs delimiters**, as with `preg_match()`: `'/^[a-z]+\z/'` or `'~^[a-z]+\z~'`, not `'^[a-z]+$'`. A pattern PHP can't compile throws `InvalidArgumentException` when the rule is created, with PHP's reason in the message. One mistake doesn't throw: `'[a-z]'` is a valid pattern, because PHP takes the brackets as delimiters. It then means the text `a-z`, so it rejects `abc`.
- **Anchor the pattern to check the whole value.** Without `^` and `\z`, a match anywhere is enough: `/[0-9]{6}/` accepts `abc123456xyz`.
- **End with `\z`, not `$`.** `$` also matches before a newline at the end, so `/^[A-Z]{2}[0-9]{6}$/` accepts `"AB123456\n"`. `\z` only matches at the very end.
- **Add `/u` for anything beyond ASCII.** Without it, PCRE works on bytes: `.` matches one byte of a multi-byte character, and `\p{L}` doesn't work properly. With `/u`, a value that isn't valid UTF-8 gets `regex_failure` (`'Malformed UTF-8 characters, possibly incorrectly encoded'`).
- **`regex_failure` means the value wasn't checked**, so it's reported in both modes: a `match: false` rule doesn't let the value through. Besides invalid UTF-8, the usual cause is a pattern that backtracks too much on a long value, such as `/(a+)+$/` (`'Backtrack limit exhausted'`). If you see that one, simplify the pattern.
- **Codes don't say what was expected.** `regex_no_match` is the same for every pattern, so write the user-facing message per field: "Order references look like AB123456."
- **Several patterns on one property** each report on their own: `#[Regex('/^[a-z]/')] #[Regex('/[0-9]\z/')]`.
- **An empty string is checked**, like any other value: `''` fails `/^[A-Z]{2}[0-9]{6}\z/`. Use `null` for "no value", or `Required` to demand one.
- **Neither the value nor the pattern appears in the violation.**
- **In the fluent API:** `Rules::create()->regex('/^[A-Z]{2}[0-9]{6}\z/')`, or `->regex('~https?://~i', match: false)`.

### JSON

`JSON` checks that a string is well-formed JSON. Use it for fields that hold JSON as text, such as a settings box in an admin form, a dashboard widget's configuration, or a payload that's stored before it's processed. It uses PHP's `json_validate()`, which checks the text without decoding it, so a large value doesn't use much memory.

```php
use Foamycastle\Validator\Rule\JSON;
use Foamycastle\Validator\Rule\MaxLength;
use Foamycastle\Validator\Rule\Required;

final class SaveWidget
{
    public function __construct(
        #[Required]
        #[MaxLength(10_000)]
        #[JSON(maxDepth: 4)]
        public ?string $config = null,
    ) {
    }
}

Validator::validate(new SaveWidget('{"title":"Sales","columns":["region","total"],}'))->codes();
// ['json_invalid']   (the trailing comma)
```

**`maxDepth` is PHP's depth, which is one more than the levels of nesting.** Set it to the deepest nesting you expect, plus one:

| `maxDepth` | Accepts | Rejects |
|---|---|---|
| `1` | Plain values only: `42`, `"text"`, `true` | `{}`, `[]` and anything containing them |
| `2` (the default) | One level: `{"a":1}`, `[1, 2]` | `{"a":{"b":1}}`, `[[1]]` |
| `3` | Two levels: `{"a":{"b":1}}` | `{"a":{"b":{"c":1}}}` |

It must be from `1` to `2147483646`; anything else throws `InvalidArgumentException`.

**Every failure gets the one code, `json_invalid`.** The violation's message is PHP's reason, from `json_last_error_msg()`, which is useful in logs:

| Message | Example |
|---|---|
| `Syntax error` | `{"a":1,}`, `{'a':1}`, `{a:1}`, a comment, `''`, a byte order mark at the start |
| `State mismatch (invalid or malformed JSON)` | `[1}` |
| `Control character error, possibly incorrectly encoded` | A real line break inside a string, instead of `\n` |
| `Malformed UTF-8 characters, possibly incorrectly encoded` | Bytes that aren't valid UTF-8 |
| `Single unpaired UTF-16 surrogate in unicode escape` | `"\ud800"` |
| `Maximum stack depth exceeded` | Nested deeper than `maxDepth` allows |

- **The reason doesn't say where the mistake is.** A person fixing their JSON will find it faster with an editor or a JSON linter.
- **Plain values are valid JSON.** `42`, `"hello"`, `true` and the text `null` all pass. If the field must hold an object, add a `Regex` for the first character: `#[Regex('/^[ \t\r\n]*\{/')]`.
- **Only strict JSON passes.** Comments, trailing commas, single quotes and unquoted keys (allowed in JSON5 and some config formats) all fail.
- **A byte order mark fails.** Some Windows editors save files with one. If you accept uploaded `.json` files, remove it before validating; this rule doesn't change the value.
- **Duplicate keys pass.** `{"a":1,"a":2}` is accepted, and `json_decode()` keeps the last value.
- **It checks, it doesn't decode.** Call `json_decode()` yourself afterwards.
- **Deeply nested input is safe.** Input built to exhaust the parser, such as hundreds of thousands of `[`, fails within milliseconds. Limit the size with `MaxLength`.
- **An empty string fails** with `Syntax error`, even without `Required`. Use `null` for "no value".
- **The value never appears in the violation.** PHP's reasons never quote it.
- **In the fluent API:** `Rules::create()->json(maxDepth: 4)`.

### In

`In` checks that a value is one of a fixed list of allowed values. Use it wherever the input picks from a set of options: a status, a sort order, a page size, a plan name.

```php
use Foamycastle\Validator\Rule\In;

final class ListPostsQuery
{
    public function __construct(
        #[In(['draft', 'published', 'archived'])]
        public ?string $status = null,

        #[In(['newest', 'oldest', 'popular'])]
        public ?string $sort = null,

        #[In(['10', '25', '50'])]
        public ?string $perPage = null,
    ) {
    }
}

Validator::validate(new ListPostsQuery($_GET['status'] ?? null, $_GET['sort'] ?? null, $_GET['per_page'] ?? null));
// ?status=deleted gives in_not_allowed at 'status'
```

**Values are compared strictly (`===`):** the type must match as well as the value. This matters most for numbers:

| Allowed list | Accepts | Rejects |
|---|---|---|
| `['10', '25', '50']` | `'25'` | `25`, `'025'`, `' 25'` |
| `[10, 25, 50]` | `25` | `'25'`, `25.0`, `'2.5e1'` |
| `['draft', 'published']` | `'draft'` | `'Draft'`, `' draft'`, `true` |

- **Form fields and query strings always arrive as strings,** so list strings for them, as in `$perPage` above. Decoded JSON keeps its numbers as numbers, so list ints there. Note that JSON `10.0` decodes to a float, which `[10, 25, 50]` rejects.
- **Strict comparison is a safety feature.** With PHP's loose `==`, `true` would match every non-empty string and `'1e1'` would match `'10'`, so a JSON body could get past the check by sending `true`.
- **Enum cases work, by identity:** `#[In([Status::Draft, Status::Published])]` allows only those two cases on a property that already holds a `Status`. The string `'draft'` doesn't match the case `Status::Draft`; to check raw input against an enum's values, use [Enum](#enum).
- **`null` passes**, like every rule except `Required`. Don't put `null` in the list to allow it; add `#[Required]` to forbid it.
- **The rejected value isn't included in the violation.**
- **For an array of choices,** combine it with `Each`: `#[Each(new In(['red', 'green', 'blue']))]` reports each bad element, such as `colors.1`.
- **Repeating it narrows the choices.** Two `#[In]` on one property only accept values that are in both lists.
- **In the fluent API,** any array works, including one built at runtime: `Rules::create()->in($allowedPlans)`.

### Range

`Range` checks that a **number's value** is between two limits. It's the counterpart to `MinLength` and `MaxLength`, which measure the length of a string or array, not the size of a number. Use it for quantities, prices, ages, ratings, page sizes, percentages and the like.

```php
use Foamycastle\Validator\Rule\Range;

final class AddToCart
{
    public function __construct(
        #[Required]
        #[Range(1, 99)]
        public int|string|null $quantity = null,

        #[Range(min: 0)]
        public int|float|string|null $tip = null,

        #[Range(1, 5)]
        public int|string|null $rating = null,
    ) {
    }
}

Validator::validate(new AddToCart($_POST['quantity'] ?? null, $_POST['tip'] ?? null, $_POST['rating'] ?? null));
// quantity=0 gives range_below; rating=6 gives range_above; tip=-1 gives range_below
```

- **Both limits are included:** `Range(1, 99)` accepts `1` and `99`.
- **Either limit can be left out** for a one-sided range: `Range(min: 0)` allows any number from 0 up, and `Range(max: 100)` any number up to 100. Name the argument when you give only one.
- **Limits can be ints or floats, and negative:** `Range(-10.5, 10.5)`.

**What counts as a number:**

| Value | Result |
|---|---|
| ints and floats: `5`, `5.5`, `-3` | compared as they are |
| plain decimal strings: `'5'`, `'-3'`, `'5.5'`, `'10.0'` | compared as numbers, so form and query-string input works |
| other numeric-looking strings: `' 5'`, `'5 '`, `'+5'`, `'.5'`, `'5.'`, `'1e1'`, `'05'`, `'0x5'`, `'1,000'` | `range_invalid_type` |
| `true`, arrays, objects | `range_invalid_type` |
| `NAN` | `range_is_nan` |
| `INF`, `-INF` | `range_infinity`, even on a one-sided range |
| `null` | passes, as with every rule except `Required` |

| Code | When | Params |
|---|---|---|
| `range_below` | the number is less than `min` | the limits that were set, e.g. `['min' => 1, 'max' => 99]` |
| `range_above` | the number is greater than `max` | the same |
| `range_invalid_type` | not a number or a plain decimal string | `['type' => 'string']` |
| `range_is_nan`, `range_infinity` | `NAN`, or an infinite float | none |

- **Strings are only converted for the comparison.** The value on your object isn't changed; `'5'` stays the string `'5'`.
- **Only plain decimals are accepted as strings**, so `'1e3'`, `'0x10'` and `' 5'` can't sneak in as numbers. If your input may contain spaces, that's for your code to handle; the validator never trims.
- **The submitted value isn't included in the violation;** only the limits are.
- **Very large numbers lose exactness.** A whole-number string too big for a PHP integer is compared as a float, which is only exact to about 15–16 digits. This only matters for limits near `PHP_INT_MAX` (about 9.2 × 10¹⁸): one more than `PHP_INT_MAX` still passes `Range(max: PHP_INT_MAX)`.
- **Repeating it narrows the range.** `#[Range(1, 100)] #[Range(min: 10)]` accepts 10 to 100.
- **For arrays of numbers,** combine it with `Each`: `#[Each(new Range(0, 5))]`.
- **In the fluent API:** `Rules::create()->range(1, 99)`, or `->range(min: 0)` for one side.

### Integer

`Integer` checks that a value is a **whole number that fits in a PHP `int`**. Use it for IDs, counts, quantities, years, page numbers: anything you'll later use as an `int`. `Numeric` isn't enough for these: it accepts `'4.5'`, `'1e3'` and `' 42 '`.

It checks only that the value is an integer, not how big it is. Pair it with `Range` for limits:

```php
use Foamycastle\Validator\Rule\Integer;
use Foamycastle\Validator\Rule\Range;

final class ShowProductPage
{
    public function __construct(
        #[Required]
        #[Integer]
        #[Range(min: 1)]
        public int|string|null $productId = null,

        #[Integer]
        #[Range(1, 500)]
        public int|string|null $page = null,
    ) {
    }
}

Validator::validate(new ShowProductPage($_GET['id'] ?? null, $_GET['page'] ?? null))->codes();
// ?id=12&page=2   → []
// ?id=12.5        → ['integer_has_fraction']
// ?id=0           → ['range_below']
// ?id=abc         → ['integer_invalid_type', 'range_invalid_type']
```

| Value | Result |
|---|---|
| `42`, `-7`, `0`, `'42'`, `'-7'`, `PHP_INT_MAX`, `PHP_INT_MIN` | passes |
| `4.2`, `'4.2'`, `'-0.5'` | `integer_has_fraction` |
| `4.0`, `'4.0'`, `-12.0` | `integer_is_float`: a whole number, but sent as a float |
| `1e19`, `'9223372036854775808'` (one past `PHP_INT_MAX`), `-1e19` | `integer_out_of_range`: too large or too small for an `int` |
| `' 5'`, `'+5'`, `'1e3'`, `'05'`, `'0x5'`, `true`, arrays, objects | `integer_invalid_type` |
| `NAN` / `INF`, `-INF` | `integer_is_nan` / `integer_infinity` |
| `null` | passes, as with every rule except `Required` |

- **`4.0` is rejected on purpose.** It's a whole number, but it's a float, and a field that passes `Integer` should hold an int (or an int-like string). JSON `{"page": 2.0}` decodes to the float `2.0`, so it's rejected too; send `2`.
- **Strings stay strings.** `'42'` passes, but your property still holds `'42'`. Convert it yourself (`(int) $query->page`) when you need the int; after `Integer` has passed, that conversion is exact.
- **Each problem has its own code,** so a form can say "must be a whole number" for `integer_has_fraction` and "is too large" for `integer_out_of_range`.
- **Its violations have no params,** and the value isn't included.
- **One value gets a less precise code:** `'-9223372036854775809'` (one below `PHP_INT_MIN`) is reported as `integer_is_float` rather than `integer_out_of_range`, because as a float it can't be told apart from `PHP_INT_MIN`. It's still rejected.
- **For arrays of IDs,** combine it with `Each`: `#[Each(new Integer())]`.
- **In the fluent API:** `Rules::create()->integer()->range(min: 1)`.

### Enum

`Enum` checks that raw input is one of a **backed enum's values**. Where your code already models a set of choices as an enum, this keeps the validation in step with it: add a case to the enum, and the validator accepts it with no other change.

```php
use Foamycastle\Validator\Rule\Enum;

enum Status: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}

enum Priority: int
{
    case Low = 1;
    case High = 2;
}

final class UpdateTicket
{
    public function __construct(
        #[Required]
        #[Enum(Status::class)]
        public ?string $status = null,

        #[Enum(Priority::class)]
        public int|string|null $priority = null,
    ) {
    }
}

$ticket = new UpdateTicket($_POST['status'] ?? null, $_POST['priority'] ?? null);

if (Validator::validate($ticket)->isValid()) {
    $status = Status::from($ticket->status);              // safe: the value is known to exist
    $priority = Priority::from((int) $ticket->priority);
}
// status=deleted → enum_invalid_value; priority=1.5 → enum_invalid_type
```

It uses the enum's own `tryFrom()`, so the comparison is exactly the enum's: `'draft'` passes, but `'Draft'`, `' draft'` and the case name `'Published'` don't.

| Enum | Passes | `enum_invalid_value` | `enum_invalid_type` |
|---|---|---|---|
| string-backed (`Status`) | `'draft'`, `Status::Draft`, a `Stringable` giving `'draft'` | `'deleted'`, `'Draft'`, `''` | `1.5`, `true`, arrays, objects, a case of another enum |
| int-backed (`Priority`) | `1`, `'1'`, `-1`/`'-1'` if that's a case, `Priority::High` | `3`, `'0'` | `'01'`, `' 1'`, `'1.5'`, `'1.0'`, `'1abc'`, `1.0`, `true` |

- **Int-backed enums accept plain integer strings,** so form and query input like `'2'` works. The format is the same as `Integer`'s: no spaces, leading zeros, signs other than `-`, or decimals.
- **A property that already holds a case passes,** as long as it's a case of the same enum.
- **Only backed enums work.** A pure enum (`enum Suit { case Hearts; }`) has no values to compare against, so `#[Enum(Suit::class)]` throws `InvalidArgumentException`, as does a class name that isn't an enum.
- **To allow only some cases,** combine it with `In`: `#[Enum(Status::class)] #[In(['draft', 'published'])]`.
- **`null` passes**, as with every rule except `Required`, and the rejected value isn't included in the violation.
- **For an array of values,** combine it with `Each`: `#[Each(new Enum(Priority::class))]`.
- **In the fluent API:** `Rules::create()->enum(Status::class)`.

## Mistakes in rule declarations throw

A rule declared with impossible arguments is a bug in your code, not bad input, so it throws an exception instead of becoming a violation. With attributes, this happens when the class is first validated; with `Rules`, when the chain is built.

| Declaration | Throws |
|---|---|
| `MinLength(0)` or less | `Exception\InvalidCountableValue` |
| `UUID('g')`, `UUID(16)` | `Exception\InvalidUUIDVersion` |
| `UUID(variant: 7)` | `Exception\InvalidUUIDVariant` |
| `Password(minLength: 0)`, or a `maxLength` below the `minLength` | `ValueError` |
| `Username(minLength: 0)`, a `maxLength` below the `minLength`, or `separators` that aren't ASCII punctuation (a letter, digit, space or non-ASCII character) | `ValueError` |
| `Slug(minLength: 0)` or a `maxLength` above 4096, or a `separator` that isn't exactly one ASCII punctuation character (empty, two characters, a letter, digit or space) | `ValueError` |
| `Slug(...)` with a `minLength` above the `maxLength`, or a non-ASCII `separator` such as `—` | `InvalidArgumentException` |
| `Regex(...)` with a pattern PHP can't compile: no delimiters (`'[a-z]+'`), an unknown modifier (`'/abc/q'`), an unclosed `[`, or an empty string | `InvalidArgumentException`, with PHP's reason in the message |
| `JSON(0)` or less, or `JSON(2147483647)` or more | `InvalidArgumentException` |
| `In([])`, an empty list | `ValueError` |
| `Range()` with neither limit, or a `min` greater than the `max` | `InvalidArgumentException` |
| `Enum(...)` with a pure enum, or a class that isn't a backed enum | `InvalidArgumentException` |
| `Each()` with no rules | `Exception\NoRulesGiven` |
| `Each(new Valid())`, or an option of the wrong type | `TypeError` |

## Writing your own rule

A rule implements `Foamycastle\Validator\Rule`:

```php
public function validate(mixed $value, string $path): array; // list<Violation>, empty when the value passes
```

To use it as an attribute, declare it as one. Attributes aren't inherited from a base class, so every rule class needs its own declaration:

```php
use Attribute;
use Foamycastle\Validator\AbstractRule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Even extends AbstractRule
{
    public const string KEY = 'even';
    public const string ODD = 'odd';

    public function validate(mixed $value, string $path): array
    {
        if ($value === null || (is_int($value) && $value % 2 === 0)) {
            return [];
        }

        return [self::violation('Must be an even integer.', $path, self::ODD)];
    }
}

// #[Even] public ?int $count = null;   or   Rules::create()->rule(new Even())
```

- **`AbstractRule`** gives you `key()` and `violation()`, which build codes as `<KEY>_<suffix>` (`even_odd`). Callers can get a full code with `Even::key(Even::ODD)`.
- **`StringRule`** does the shared string handling for you: skipping `null`, the type check, and casting a `Stringable`. Extend it and implement `validateThis(mixed $value, string $path): array`, which only ever receives a string.
- **Rules must be stateless.** One rule object checks many values: the `Validator` caches the rules created for each class, and chains are reused. Keep a call's violations in a local variable and return them; never store anything on the rule.
- **Never put the value itself in the message or params.** Put measurements there instead, such as `Violation::actualExpected($length, $minimum)`.

## Performance and caching

The first time the `Validator` sees a class, it works out which properties have which rules and creates the rule objects. It keeps that for the rest of the PHP process, so every later object of that class only has its values read and checked. Only class information is cached, never values.

In tests, call `Validator::clearCache()` to start from an empty cache.

## Running the tests

```bash
composer install
composer test
```
