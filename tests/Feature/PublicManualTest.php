<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicManualTest extends TestCase
{
    public function test_public_manual_can_be_previewed_without_authentication(): void
    {
        $response = $this->get(route('public.manual.preview'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('public-manual.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_public_manual_can_be_downloaded_without_authentication(): void
    {
        $response = $this->get(route('public.manual.download'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('public-manual.pdf', $response->headers->get('Content-Disposition'));
    }
}
