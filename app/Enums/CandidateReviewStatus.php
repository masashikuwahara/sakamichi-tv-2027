<?php

declare(strict_types=1);

namespace App\Enums;

enum CandidateReviewStatus: string
{
    case New = 'new';
    case AwaitingEvidence = 'awaiting_evidence';
    case AcceptedConfirmed = 'accepted_confirmed';
    case AcceptedProvisional = 'accepted_provisional';
    case Rejected = 'rejected';
    case Duplicate = 'duplicate';
}
