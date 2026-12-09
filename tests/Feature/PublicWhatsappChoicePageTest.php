<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicWhatsappChoicePageTest extends TestCase
{
    public function test_whatsapp_choice_page_waits_for_the_user_to_choose(): void
    {
        $html = view('public.whatsapp-redirect', [
            'appLink' => 'whatsapp://send?phone=6281234567890&text=Pesan',
            'webLink' => 'https://web.whatsapp.com/send?phone=6281234567890&text=Pesan',
        ])->render();

        self::assertStringContainsString('Pilih Cara Membuka WhatsApp', $html);
        self::assertStringContainsString('href="whatsapp://send?phone=6281234567890&amp;text=Pesan"', $html);
        self::assertStringContainsString('href="https://web.whatsapp.com/send?phone=6281234567890&amp;text=Pesan"', $html);
        self::assertStringContainsString('href="'.route('public.beranda').'"', $html);
        self::assertStringContainsString('Kembali ke halaman publik', $html);
        self::assertStringContainsString('whatsapp-return-button', $html);
        self::assertStringNotContainsString('window.location', $html);
        self::assertStringNotContainsString('setTimeout', $html);
    }

    public function test_room_booking_choice_buttons_register_the_selection_before_opening_whatsapp(): void
    {
        $html = view('public.whatsapp-redirect', [
            'appLink' => 'whatsapp://send?phone=6281234567890&text=Pesan',
            'webLink' => 'https://web.whatsapp.com/send?phone=6281234567890&text=Pesan',
            'bookingChoiceUrl' => route('public.pengajuan.whatsapp'),
            'bookingLock' => null,
        ])->render();

        self::assertStringContainsString('action="'.route('public.pengajuan.whatsapp').'" method="POST"', $html);
        self::assertStringContainsString('name="destination" value="app"', $html);
        self::assertStringContainsString('name="destination" value="web"', $html);
    }
}
