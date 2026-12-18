<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Email thông báo gửi kèm hộp thư in-app (một người nhận mỗi thư). */
class CenterNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $title,
        public string $body,
        public string $link = '',
        public string $type = 'chung',
        public string $recipientName = ''
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'no-reply@mathcenter.local'),
                (string) config('mail.from.name', 'MathCenter')
            ),
            subject: '[' . config('app.name', 'MathCenter') . '] ' . $this->title
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.center-notification',
            with: [
                'title' => $this->title,
                'body' => $this->body,
                'link' => $this->link,
                'type' => $this->type,
                'recipientName' => $this->recipientName,
            ]
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
