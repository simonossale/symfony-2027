<?php

declare(strict_types=1);

namespace App\Enum;

enum ServiceCode: string
{
    case APPLICATION_EXTRA = 'APPLICATION_EXTRA';
    case CV_ANALYSIS = 'CV_ANALYSIS';
    case CV_ADVICE = 'CV_ADVICE';
    case COVER_LETTER = 'COVER_LETTER';
    case INTERVIEW_PREP = 'INTERVIEW_PREP';
    case MATCH_FACTS = 'MATCH_FACTS';
    case JOB_SEARCH = 'JOB_SEARCH';
    case ASSISTANT = 'ASSISTANT';
}
