<?php
$GLOBALS['FE_MOD']['application']['coach_pool'] = \Koboldsoft\CoachPoolBundle\Module\CoachPoolModule::class;

$GLOBALS['FE_MOD']['application']['coach_pool_review'] = \Koboldsoft\CoachPoolBundle\Module\CoachPoolModule::class;

$GLOBALS['TL_CRON']['minutely'][] = [\Koboldsoft\CoachPoolBundle\Service\NumberAllocator::class, 'cron'];
