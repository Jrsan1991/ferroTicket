<?php

namespace App\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * El correo de un reporte programado: las cifras del periodo y el archivo adjunto.
 */
class ReporteProgramadoCorreo extends Mailable
{
    /**
     * @param  array<string, mixed>  $resumen  La sección "resumen" del reporte.
     */
    public function __construct(
        public string $nombre,
        public string $periodo,
        public array $resumen,
        public string $archivo,
        private readonly string $contenido,
        private readonly string $tipoMime,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->nombre}: {$this->periodo} - Tren de la Libertad");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.reportes.programado');
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->contenido, $this->archivo)->withMime($this->tipoMime),
        ];
    }
}
