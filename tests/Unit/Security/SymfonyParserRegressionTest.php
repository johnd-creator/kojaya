<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Mime\Header\ParameterizedHeader;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Parser;

class SymfonyParserRegressionTest extends TestCase
{
    public function test_get_access_matcher_also_matches_head_without_allowing_post(): void
    {
        $matcher = new MethodRequestMatcher(['GET']);

        self::assertTrue($matcher->matches(Request::create('/admin', 'GET')));
        self::assertTrue($matcher->matches(Request::create('/admin', 'HEAD')));
        self::assertFalse($matcher->matches(Request::create('/admin', 'POST')));
        self::assertFalse((new MethodRequestMatcher(['POST']))->matches(Request::create('/admin', 'HEAD')));
    }

    public function test_private_proxy_shortcut_does_not_trust_public_ipv4_embedded_in_ipv6(): void
    {
        $originalProxies = Request::getTrustedProxies();
        $originalHeaders = Request::getTrustedHeaderSet();

        try {
            Request::setTrustedProxies(['private_ranges'], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO);
            foreach (['::ffff:203.0.113.7', '2002:cb00:7107::', '64:ff9b::cb00:7107'] as $address) {
                $request = Request::create('http://origin.example.test/reset-password', server: [
                    'REMOTE_ADDR' => $address,
                    'HTTP_X_FORWARDED_FOR' => '10.0.0.9',
                    'HTTP_X_FORWARDED_HOST' => 'untrusted.example.test',
                    'HTTP_X_FORWARDED_PROTO' => 'https',
                ]);

                self::assertSame($address, $request->getClientIp());
                self::assertSame('origin.example.test', $request->getHost());
                self::assertFalse($request->isSecure());
            }

            $trusted = Request::create('http://origin.example.test/', server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https']);
            self::assertTrue($trusted->isSecure());
        } finally {
            Request::setTrustedProxies($originalProxies, $originalHeaders);
        }
    }

    public function test_front_controller_prefix_cannot_alias_a_protected_path(): void
    {
        foreach (['/index.phpadmin', '/index%2Ephpadmin', '/%69ndex.phpadmin'] as $uri) {
            $request = Request::create($uri, server: ['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/srv/synthetic/index.php', 'PHP_SELF' => '/index.php']);
            self::assertNotSame('/admin', $request->getPathInfo());
        }

        $request = Request::create('/index.php/admin', server: ['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/srv/synthetic/index.php', 'PHP_SELF' => '/index.php']);
        self::assertSame('/admin', $request->getPathInfo());
    }

    public function test_mime_parameter_names_reject_header_injection_and_preserve_attachments(): void
    {
        $header = new ParameterizedHeader('Content-Disposition', 'attachment', ['filename' => 'invoice.pdf']);
        self::assertStringContainsString('filename=invoice.pdf', $header->getBodyAsString());

        $this->expectException(RfcComplianceException::class);
        $header->setParameter("filename\r\nX-Injected", 'synthetic');
    }

    #[DataProvider('cacheControlWhitespace')]
    public function test_request_cache_control_preserves_directives_with_long_whitespace(string $whitespace): void
    {
        $request = new Request(server: ['HTTP_CACHE_CONTROL' => 'no-cache'.$whitespace.', max-age=60']);

        self::assertTrue($request->headers->getCacheControlDirective('no-cache'));
        self::assertSame('60', $request->headers->getCacheControlDirective('max-age'));
    }

    public static function cacheControlWhitespace(): array
    {
        return ['spaces' => [str_repeat(' ', 25)], 'tabs' => [str_repeat("\t", 25)]];
    }

    public function test_ordinary_and_quoted_http_values_remain_compatible(): void
    {
        $request = new Request(server: ['HTTP_CACHE_CONTROL' => 'no-cache, max-age=60', 'HTTP_ACCEPT' => 'text/html, application/json;q=0.8']);

        self::assertTrue($request->headers->getCacheControlDirective('no-cache'));
        self::assertSame('60', $request->headers->getCacheControlDirective('max-age'));
        self::assertSame(['text/html', 'application/json'], $request->getAcceptableContentTypes());
        self::assertSame(['filename', 'invoice, copy.pdf'], HeaderUtils::split('filename="invoice, copy.pdf"', '='));
        self::assertSame('proof token', Cookie::fromString('proof=proof%20token; Path=/; HttpOnly', true)->getValue());
    }

    public function test_whitespace_remains_supported_as_a_header_separator(): void
    {
        self::assertSame(['foo', 'bar'], HeaderUtils::split('foo bar', ' '));
        self::assertSame(['foo', 'bar'], HeaderUtils::split("foo\tbar", "\t"));
    }

    #[DataProvider('unterminatedInlineCollections')]
    public function test_yaml_inline_lexer_obeys_nesting_limit_and_parser_can_be_reused(string $input): void
    {
        $parser = new Parser(8);

        try {
            $parser->parse($input);
            self::fail('Deep inline input must be rejected by the nesting guard.');
        } catch (ParseException $exception) {
            self::assertStringContainsString('Maximum nesting depth of 8 exceeded', $exception->getMessage());
        }

        self::assertSame(['roles' => ['admin', 'member']], $parser->parse('roles: [admin, member]'));
    }

    public static function unterminatedInlineCollections(): array
    {
        return [
            'sequence' => [str_repeat('[', 9)],
            'mapping' => [str_repeat('{', 9)],
            'mixed' => [str_repeat('[{a: ', 5)],
        ];
    }

    public function test_balanced_yaml_at_nesting_limit_and_frontmatter_remain_supported(): void
    {
        $parser = new Parser(8);
        $expected = 'value';
        for ($depth = 0; $depth < 8; $depth++) {
            $expected = [$expected];
        }

        self::assertSame($expected, $parser->parse(str_repeat('[', 8).'value'.str_repeat(']', 8)));
        self::assertSame(['title' => 'Panduan', 'roles' => ['admin', 'member'], 'published' => true], $parser->parse("title: Panduan\nroles: [admin, member]\npublished: true"));
    }
}
