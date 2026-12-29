<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Instructions printed below the interview details on call letters and in the call letter email.
 * Admin writes them in the staff panel (Interviews > Instructions), separately for online and in-person interviews.
 */
final class InterviewInstructions
{
    public const KEY = 'interview.instructions';

    public const MODES = ['online' => 'Online interview', 'in_person' => 'In-person interview'];

    public const DEFAULTS = [
        'online' => "Join from a quiet, well-lit room using a laptop or phone with a working camera, microphone and a stable internet connection.\nJoin the meeting 15 minutes before the reporting time using the link on this call letter. Do not share the link with anyone.\nUse your full name as given in the application as your display name.\nKeep your call letter, a government photo ID and the originals of the documents you uploaded ready; you may be asked to show them on camera.\nNo one else may be present in the room or help you during the interview. Keep your camera on throughout.\nIf you are disconnected, rejoin with the same link at once. If you cannot join, write to the admissions office immediately.\nThe merit list is made out of 100: 85 from your verified CUET (UG) 2027 score and 15 from the interview.\nBeing called for an interview does not guarantee admission.",
        'in_person' => "Report at the venue at the time given above. Late arrivals may not be interviewed.\nBring this call letter (printed or on your phone), a government photo ID, and the originals of the documents you uploaded, with one set of self-attested photocopies.\nChristian-category applicants must also bring the original baptism certificate and the priest's letter.\nThe merit list is made out of 100: 85 from your verified CUET (UG) 2027 score and 15 from the interview.\nBeing called for an interview does not guarantee admission.",
    ];

    /** @return array{online: string, in_person: string} */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) Setting::get(self::KEY, []), self::DEFAULTS));
    }

    /** One instruction per line, blank lines dropped. @return string[] */
    public static function lines(string $mode): array
    {
        $text = self::all()[$mode] ?? self::all()['in_person'];

        return array_values(array_filter(array_map('trim', preg_split('/\R/', $text))));
    }
}
