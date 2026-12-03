<?php

namespace App\Support;

// Suggested terms and conditions, used to pre-fill a company's wording. The company admin owns the
// final text: it can be edited or cleared any time under Company settings. This is general commercial
// wording, not legal advice; ACAS should have it reviewed before it is relied on.
class DefaultTerms
{
    public static function invoice(string $companyName, ?string $type): string
    {
        $n = $companyName !== '' ? $companyName : 'the Company';

        $general = [
            "1. Quotations are valid for the period shown on them. Prices may change after that date or when the supplier's costs change.",
            "2. A sale is confirmed when {$n} accepts the order and the agreed payment, deposit or approved payment arrangement has been received.",
            '3. Payment is due by the date shown on the invoice. Receipts are issued for every payment, and balances stay due until cleared. Late payment may delay delivery or further orders.',
            '4. Delivery or collection dates are estimates. The customer must inspect goods on delivery or collection and report any shortage or damage straight away, and in any case within 48 hours.',
            '5. Ownership of goods stays with the Company until they are paid for in full.',
            '6. Returns, refunds and exchanges are at the Company\'s discretion and only for goods that are defective, wrongly supplied or damaged on arrival, reported within the period above. Returns are recorded through a credit note.',
            "7. {$n} is not liable for loss or delay caused by events outside its control.",
            '8. Any dispute will first be settled by discussion between the parties, and otherwise under the laws of the Federal Republic of Nigeria.',
        ];

        $extra = match ($type) {
            'pharmacy' => [
                '9. Medicines and health products must be checked for name, strength and expiry date at the point of supply. Medicines cannot be returned once they have left the premises unless they were wrongly supplied or defective.',
                '10. Health services are provided as agreed in the quotation or contract. Recurring and contract services are invoiced on the schedule in the agreement.',
            ],
            'properties' => [
                '9. A property or plot may be held provisionally for 48 hours without payment. The hold ends automatically unless the reservation fee or deposit is paid, or management approves an extension.',
                '10. Payment plans (outright, instalments or special arrangements) are as approved in writing. A missed instalment may lead to the plan being reviewed or the allocation being withdrawn, in line with the agreement signed.',
                '11. Land and building sales are quoted exclusive of any charge that the law or the relevant authority requires the buyer to pay (such as registration or survey fees), unless stated otherwise.',
            ],
            'energy' => [
                '9. Equipment carries the manufacturer\'s warranty from the date of sale for the period stated on the product. The warranty does not cover damage from misuse, unauthorised repair or installation by other parties.',
                '10. Serial numbers are recorded against the sale. Warranty claims need the serial number and proof of purchase.',
                '11. Installation is included, optional or charged separately as shown on the quotation. Site conditions that need extra work will be quoted before that work starts.',
            ],
            'trading' => [
                '9. For goods sourced or imported on the customer\'s behalf, quoted prices depend on supplier prices and exchange rates at the time and may be revised before the purchase order is placed.',
                '10. Lead times depend on suppliers, shipping, customs clearance and other third parties and are estimates only. Duties, freight and clearing charges are as shown on the quotation or invoice.',
                '11. Goods sourced specially to the customer\'s order cannot be cancelled once the supplier has been paid.',
            ],
            'automotive' => [
                '9. Vehicle sales are made as described on the quotation. The vehicle should be inspected before purchase, and registration and documents are handed over only after full payment.',
                '10. Repair and servicing work is done on the estimate agreed with the customer. Extra work is carried out only after the customer approves it. Parts and labour carry the warranty period stated on the job card.',
                '11. Vehicles left for work are at the owner\'s risk for items not declared on the job card, and storage charges may apply when a vehicle is not collected within 7 days of notice that it is ready.',
                '12. Logistics services are charged per the agreed trip price (distance, weight, fixed or contract rate). Loss or damage to goods in transit must be reported on delivery.',
            ],
            'agric_services' => [
                '9. Services are delivered on the programme or scope agreed in the quotation. Results in farming depend on weather, pests, disease and farm conditions that no service provider controls, so outcomes cannot be guaranteed.',
                '10. Inputs (seeds, fertiliser, feed, agrochemicals) must be stored and used as directed. Perishable and live inputs cannot be returned once delivered.',
            ],
            'rice', 'poultry', 'fishing', 'plantation', 'farms' => [
                '9. Farm products are perishable. They must be checked on delivery or collection, and cannot be returned once accepted unless they were wrongly supplied or not fit for sale at that time.',
                '10. Prices follow the current price list and may change with market conditions until the order is confirmed.',
            ],
            'hotel' => [
                '9. Reservations are held as confirmed. Cancellations and no-shows may be charged as agreed at booking. Check-in and check-out times are as advised by the hotel.',
                '10. Guests are responsible for damage to hotel property and for their personal belongings.',
            ],
            'hair_vendor' => [
                '9. Hair products and wigs are returnable only if unused, in original packaging and reported within 48 hours. Products that have been worn, altered or washed cannot be returned.',
            ],
            default => [],
        };

        return implode("\n", array_merge($general, $extra));
    }

    public static function receipt(string $companyName, ?string $type): string
    {
        return match ($type) {
            'pharmacy' => 'Please check your medicines before you leave. Medicines cannot be returned once they leave the premises unless wrongly supplied. Thank you.',
            'properties' => 'This receipt confirms payment received. It is not a transfer of title. Please keep it safe. Thank you.',
            'rice', 'poultry', 'fishing', 'plantation', 'farms' => 'Please check your goods on delivery or collection. Perishable goods cannot be returned once accepted. Thank you.',
            default => 'Goods sold are not returnable except where defective or wrongly supplied. Keep this receipt as proof of payment. Thank you for your patronage.',
        };
    }
}
