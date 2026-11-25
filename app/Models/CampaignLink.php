<?php

namespace App\Models;

use Database\Factories\CampaignLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A tracked link (Members → Campaign links): example.com/go/{slug} opens its page of the site with
 * utm_source, utm_medium and utm_campaign, which Visits records with the visit; the visits, sign-ups
 * and payments that follow are counted for it. Its clicks are counted as they happen.
 */
#[Fillable(['slug', 'name', 'source', 'medium', 'campaign', 'destination', 'note', 'is_active', 'created_by'])]
class CampaignLink extends Model
{
    /** @use HasFactory<CampaignLinkFactory> */
    use HasFactory;

    /** Platforms offered when making a link (any other can be typed). */
    public const SOURCES = ['tiktok', 'instagram', 'snapchat', 'x', 'youtube', 'linkedin', 'facebook', 'telegram', 'whatsapp', 'google', 'email', 'partner', 'other'];

    /** How the link is used. */
    public const MEDIUMS = ['social', 'paid', 'story', 'post', 'video', 'email', 'referral', 'print'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'clicks' => 'integer', 'last_clicked_at' => 'datetime'];
    }

    /** The short address to share. */
    public function shortUrl(): string
    {
        return route('campaign-links.go', $this->slug);
    }

    /** The full address with its UTM tags (what the short one opens). */
    public function trackedUrl(): string
    {
        $url = url($this->destination);

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query([
            'utm_source' => $this->source, 'utm_medium' => $this->medium, 'utm_campaign' => $this->campaign,
        ]);
    }

    /** Its tags, as a visit records them, to match visits to it. */
    public function key(): string
    {
        return implode('|', [$this->source, $this->medium, $this->campaign]);
    }
}
