<?php

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Storage;

class QrCodeGeneratorService
{
    /**
     * Generate QR code image and return the file path.
     */
    public function generateQrCode(array $options): string
    {
        $foregroundColor = $this->hexToColor($options['foreground_color'] ?? '#000000');
        $backgroundColor = $this->hexToColor($options['background_color'] ?? '#FFFFFF');

        $logoPath = $options['logo_path'] ?? '';
        if ($logoPath !== '' && ! is_file($logoPath)) {
            $logoPath = '';
        }
        $logoResizeWidth = $logoPath !== '' ? ($options['logo_resize_width'] ?? null) : null;

        $builder = new Builder(
            writer: new PngWriter,
            writerOptions: [],
            validateResult: filter_var(env('QR_VALIDATE_RESULT', false), FILTER_VALIDATE_BOOL),
            data: $options['content'],
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: $options['size'] ?? 300,
            margin: $options['margin'] ?? 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: $foregroundColor,
            backgroundColor: $backgroundColor,
            logoPath: $logoPath,
            logoResizeToWidth: $logoResizeWidth,
        );

        // Build the QR code
        $result = $builder->build();

        // Generate unique filename
        $filename = 'qr-codes/'.uniqid('qr_', true).'.png';

        // Save to storage
        Storage::disk('public')->put($filename, $result->getString());

        return $filename;
    }

    /**
     * Generate QR code content based on type and data.
     */
    public function generateContent(string $type, string $content): string
    {
        return match ($type) {
            'url' => $this->validateUrl($content),
            'wifi' => $this->generateWifiContent($content),
            'phone' => $this->generatePhoneContent($content),
            'sms' => $this->generateSmsContent($content),
            'whatsapp' => $this->generateWhatsAppContent($content),
            'email' => $this->generateEmailContent($content),
            'vcard' => $this->generateVCardContent($content),
            'location' => $this->generateLocationContent($content),
            'text' => $content,
            default => $content,
        };
    }

    /**
     * Validate and format URL.
     */
    private function validateUrl(string $url): string
    {
        // Add protocol if missing
        if (! preg_match('/^https?:\/\//', $url)) {
            $url = 'https://'.$url;
        }

        // Validate URL
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Invalid URL format');
        }

        return $url;
    }

    /**
     * Generate WiFi QR code content.
     * Expected format: WIFI:T:WPA;S:NetworkName;P:Password;H:false;;
     */
    private function generateWifiContent(string $content): string
    {
        $data = json_decode($content, true);

        if (! $data || ! isset($data['ssid'])) {
            throw new \InvalidArgumentException('Invalid WiFi data format');
        }

        $security = $data['security'] ?? 'WPA';
        $password = $data['password'] ?? '';
        $hidden = isset($data['hidden']) && $data['hidden'] ? 'true' : 'false';

        return "WIFI:T:{$security};S:{$data['ssid']};P:{$password};H:{$hidden};;";
    }

    /**
     * Generate phone QR code content.
     */
    private function generatePhoneContent(string $content): string
    {
        // Remove non-numeric characters except +
        $phone = preg_replace('/[^+\d]/', '', $content);

        if (empty($phone)) {
            throw new \InvalidArgumentException('Invalid phone number format');
        }

        return "tel:{$phone}";
    }

    /**
     * Generate SMS QR code content.
     */
    private function generateSmsContent(string $content): string
    {
        $data = json_decode($content, true);

        if (! $data || ! isset($data['phone'])) {
            throw new \InvalidArgumentException('Invalid SMS data format');
        }

        $phone = preg_replace('/[^+\d]/', '', $data['phone']);
        $message = $data['message'] ?? '';

        return "sms:{$phone}?body=".urlencode($message);
    }

    /**
     * Generate WhatsApp QR code content.
     */
    private function generateWhatsAppContent(string $content): string
    {
        $data = json_decode($content, true);

        if (! $data || ! isset($data['phone'])) {
            throw new \InvalidArgumentException('Invalid WhatsApp data format');
        }

        $phone = preg_replace('/[^+\d]/', '', $data['phone']);
        $message = $data['message'] ?? '';

        return "https://wa.me/{$phone}?text=".urlencode($message);
    }

    /**
     * Generate email QR code content.
     */
    private function generateEmailContent(string $content): string
    {
        $data = json_decode($content, true);

        if (! $data || ! isset($data['email'])) {
            throw new \InvalidArgumentException('Invalid email data format');
        }

        if (! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email format');
        }

        $subject = $data['subject'] ?? '';
        $body = $data['body'] ?? '';

        return "mailto:{$data['email']}?subject=".urlencode($subject).'&body='.urlencode($body);
    }

    /**
     * Generate vCard QR code content.
     */
    private function generateVCardContent(string $content): string
    {
        $data = json_decode($content, true);

        if (! $data || ! isset($data['name'])) {
            throw new \InvalidArgumentException('Invalid vCard data format');
        }

        $vcard = "BEGIN:VCARD\n";
        $vcard .= "VERSION:3.0\n";
        $vcard .= "FN:{$data['name']}\n";

        if (! empty($data['organization'])) {
            $vcard .= "ORG:{$data['organization']}\n";
        }

        if (! empty($data['phone'])) {
            $vcard .= "TEL:{$data['phone']}\n";
        }

        if (! empty($data['email'])) {
            $vcard .= "EMAIL:{$data['email']}\n";
        }

        if (! empty($data['url'])) {
            $vcard .= "URL:{$data['url']}\n";
        }

        $vcard .= 'END:VCARD';

        return $vcard;
    }

    /**
     * Generate location QR code content.
     */
    private function generateLocationContent(string $content): string
    {
        $data = json_decode($content, true);

        if (! is_array($data) || ! isset($data['latitude'], $data['longitude'])) {
            throw new \InvalidArgumentException('Invalid location data format');
        }

        $latitude = (float) $data['latitude'];
        $longitude = (float) $data['longitude'];

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new \InvalidArgumentException('Invalid location coordinates');
        }

        return "https://www.google.com/maps?q={$latitude},{$longitude}";
    }

    /**
     * Convert hex color to Color object.
     */
    private function hexToColor(string $hex): Color
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (strlen($hex) !== 6) {
            throw new \InvalidArgumentException('Invalid hex color format');
        }

        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        return new Color($r, $g, $b);
    }

    /**
     * Delete QR code image file.
     */
    public function deleteQrCodeImage(?string $imagePath): void
    {
        if ($imagePath && Storage::disk('public')->exists($imagePath)) {
            Storage::disk('public')->delete($imagePath);
        }
    }
}
