<?php
// src/EventListener/DataContainer/VertriebsteamMemberDeleteCallbackListener.php
namespace App\EventListener\DataContainer;

use Contao\CoreBundle\ServiceAnnotation\Callback;
use Contao\DataContainer;

use Doctrine\DBAL\Connection;

/**
 * @Callback(table="mm_vertriebsteam_member", target="config.ondelete_callback")
 */
class VertriebsteamMemberDeleteCallbackListener
{

    private $db;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function __invoke(DataContainer $dc): void
    {
        if (!$dc->id) {
            return;
        }

      
        $coachId = (int) $dc->activeRecord->id_coach;
        $this->db->update('tl_member', ['vertriebsteam' => 0], ['id' => $coachId]);
        (new MemberUpdateCallbackListener($this->db))->syncHubSpotTeam($coachId);
         
      
        
    }
}
        