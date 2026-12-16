<?php

namespace App\Services;

/** Editorial starting points. Variable commitments are drawn from published settings. */
final class Guidebook
{
    public static function entries(array $brand): array
    {
        $minutes = $brand['measurement_minutes'];
        $fitting = $brand['fitting_minutes'];
        $percent = $brand['deposit_percent'];

        return [
            '/guides' => ['Shopping guides', 'Plan a visit, compare ready-made pieces and learn what happens after you order.'],
            '/guides/compare' => ['Compare pieces', 'Compare the material, cut and included pieces. Open a listing to check availability for your branch and size.'],
            '/services/tailoring' => ['Made-to-measure tailoring', $brand['intro'],
                'Bring a reference for the cut and occasion you have in mind. A tailor will record your preferences and take measurements in person. Review the fabric, pieces, price and delivery date together before approving the quote.',
                "A fitting usually takes $fitting minutes. Try the garments on with your intended shoes and shirt. The team checks the shoulders, balance, sleeves and trouser break and arranges any adjustments."],
            '/services/measurements' => ['Measurement visits', "Choose a branch, then sign in to request a visit. Allow about $minutes minutes. No deposit or self-measurements are needed to book.",
                'Enter your contact details and mention your event date if you have one. A requested appointment is provisional until the branch confirms it. Check your account to reschedule or cancel.',
                'When will my suit be ready? The workshop checks your cloth, fitting schedule and production capacity before agreeing to a date. Your event date alone does not reserve a completion date.'],
            '/guides/sizing' => ['Finding your size', $brand['size_guide'],
                'Suits and shoes use separate sizes. Follow the system on the listing. Never assume that the same number in two systems represents the same fit.',
                'Clothing · '.$brand['suit_system']."\n".$brand['suit_chart'],
                'Footwear · '.$brand['shoe_system']."\n".$brand['shoe_chart']],
            '/guides/fabrics' => ['Choosing fabric', 'Start with the season and the occasion. Compare drape and texture in daylight, and ask how each cloth will hold its shape during wear.',
                'For a custom order, bring any fabric you already own to the visit. Ask the team to check the condition and usable length before agreeing to a design.'],
            '/guides/care' => ['Caring for your wardrobe', 'Use the care instructions on your piece. Air a jacket between wears and support both shoulders on a broad hanger. Allow damp shoes to dry naturally away from direct heat.'],
            '/guides/ordering' => ['Ordering ready-made pieces', 'Choose your size, add the piece to your bag and select a branch. Sign in to review the total and request an order.',
                'Wait for approval before paying. Check the account and deadline on your order. When proof is needed, upload it through your private order page. Staff verify the transfer before releasing goods.'],
            '/policies/deposits' => ['Tailoring deposits', "The standard deposit is $percent% of your accepted tailoring quote. Your written quote gives the amount due for your job. No deposit is collected when requesting a measurement visit.",
                'Review the promised date, additional charges and balance schedule before accepting. Contact the branch before changing the design.'],
            '/services/alterations' => ['Alterations and fittings', 'Bring the piece and the shoes you plan to wear with it. Tell the tailor where movement feels restricted. The team needs to inspect the seams and available cloth before confirming the changes, price and timing.'],
            '/policies/returns' => ['Returns and exchanges', $brand['policies'],
                'Contact the selling branch with your order number and keep the garment, tags and receipt together while the team checks eligibility.'],
            '/policies/pickup' => ['Collection from a branch', $brand['pickup'],
                'Check the branch address and opening hours before travelling. If someone else will collect, arrange authorization with the branch first.'],
            '/policies/delivery' => ['Delivery options', $brand['delivery'],
                'Choose an available branch at checkout to see charges for your order. Ask the team to confirm your area and expected timing.'],
            '/guides/questions' => ['Frequently asked questions', 'How do I know which pieces are included? Each product lists its contents. A showroom pairing previews a look. Review the separate items in your bag before ordering.',
                'Can I book without knowing my size? Yes. The tailor takes your measurements in person.',
                'Can I pay before my order is accepted? Wait for approval and follow the payment details shown on your order.'],
        ];
    }
}
