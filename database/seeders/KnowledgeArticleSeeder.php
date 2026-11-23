<?php

namespace Database\Seeders;

use App\Modules\Shared\Models\KnowledgeArticle;
use Illuminate\Database\Seeder;

class KnowledgeArticleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['volumetric-weight', 'SHIPPING', 'Volumetric Weight', 'Carriers compare actual weight with the space occupied by your shipment. Enter the length, width, height, quantity, and actual weight of every package. The booking estimate uses the chargeable weight for your route.'],
            ['hs-code', 'CUSTOMS', 'Choosing an HS Code', 'The Harmonized System code identifies goods by classification. Use the commodity, material, and intended use to select a code. Check the destination customs tariff for any national suffix or restrictions.'],
            ['asean-customs', 'CUSTOMS', 'ASEAN Customs Documents', 'Cross-border shipments can require a packing list and commodity-specific permits. Upload documents from the Cargo & Customs Docs tab. Operators review required documents before sealing the manifest.'],
            ['atiga-form-d', 'CUSTOMS', 'ATIGA Form D and Import Duties', 'Eligible ASEAN-origin goods may qualify for preferential duty with valid proof of origin. Booking estimates compare ordinary and preferential duties. The destination authority determines the final duty and import tax.'],
            ['qris', 'PAYMENT', 'Paying with QRIS', 'Open the invoice and scan the displayed QR code in a supported payment app. Pay the exact amount shown on the checkout. Refresh the invoice to check the settlement status before paying again.'],
            ['escrow', 'PAYMENT', 'How Escrow Works', 'FastCargo holds settled funds in escrow and records releases at shipment milestones. Open the invoice or shipment payment tab to follow settlement. Report disputes from the shipment detail.'],
            ['claims', 'CLAIMS', 'Submitting a Shipment Claim', 'Open the shipment detail and select Report Issue / Claim. Describe the issue and provide any inspection photos or delivery evidence. Track the claim status from the same page.'],
            ['delivery-slots', 'SHIPPING', 'Delivery Slots and Self-pickup', 'Once the shipment reaches its destination hub, the recipient receives a link to choose a delivery window or self-pickup. The operator sees the confirmed preference during delivery planning.'],
        ] as [$slug, $category, $title, $body]) {
            $existing = KnowledgeArticle::where('slug', $slug)->first();
            KnowledgeArticle::updateOrCreate(['slug' => $slug], $existing ? [] : [
                'category' => $category, 'title' => $title, 'body_markdown' => $body, 'locale' => 'en', 'is_published' => true,
            ]);
        }
    }
}
