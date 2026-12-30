<?php

namespace App\Domain\Signing;

/** What a signature means. Shown with the signer's name and time wherever the signature is displayed. */
enum Meaning: string
{
    case Authored = 'authored';
    case Reviewed = 'reviewed';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Released = 'released';
    case Verified = 'verified';
    case Acknowledged = 'acknowledged'; // read and understood (training)
}
