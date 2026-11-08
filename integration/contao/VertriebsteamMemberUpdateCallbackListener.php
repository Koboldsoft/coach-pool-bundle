<?php
// src/EventListener/DataContainer/VertriebsteamMemberUpdateCallbackListener.php
namespace App\EventListener\DataContainer;

use Contao\CoreBundle\ServiceAnnotation\Callback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;

/**
 * @Callback(table="mm_vertriebsteam_member", target="config.onsubmit_callback")
 */
class VertriebsteamMemberUpdateCallbackListener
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
        $row = $this->db->fetchAssociative(
            'SELECT id_coach, id_vertriebsteam FROM mm_vertriebsteam_member WHERE id = ?',
            [(int) $dc->id]
        );
        if (!$row) { return; }
        $coachId = (int) $row['id_coach'];
        $teamId = (int) $row['id_vertriebsteam'];
        if ((int)$coachId > 0) {
            $this->db->update(
                'tl_member', 
                ['vertriebsteam' => (int)$teamId], 
                ['id' => (int)$coachId]
            );
            (new MemberUpdateCallbackListener($this->db))->syncHubSpotTeam((int) $coachId);
        }
         
      
        
    }
}