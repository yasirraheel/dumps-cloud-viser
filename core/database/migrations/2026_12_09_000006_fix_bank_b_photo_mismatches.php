<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bank B photo alignment, from the unverified-only audit of
 * 2026-12-09 against the original source photos (FINDINGS.md).
 * Asif verified Bank A himself and asked for Bank B to be fixed so
 * he can complete it; no other bank is touched.
 *
 * Five Bank B rows held a completely different question than their
 * photo (#65 PMF/PFS title, #68 WAN topology, #70 threat type,
 * #75 backdoor threat, #76 AAA accounting). The rest are title or
 * option wording that drifted from the photo (#51, #55, #56, #58,
 * #62, #64, #67, #71, #72, #73, #74, #77, #87, #91). Every row is
 * aligned to its photo's exact text and correct answer.
 *
 * Note on #72 (id 75): the photo itself prints the host as
 * 10.1.1.4 while its exhibit routes are 10.0.1.x; the title is set
 * to the photo's exact text, as with every other question.
 *
 * Every update is guarded by the exact value the audit found in
 * the 2026-12-09 database dump, so the migration only changes rows
 * still holding the wrong text and is safe to re-run.
 */
return new class extends Migration {
    public function up(): void
    {
        // [question id, audited title, photo title]
        $titles = [
            [58, 'An administrator is configuring a Cisco Catalyst switch so that it will accept management connections only from hosts in the 203.0.113.0/24 network. Other traffic passing through the switch must transit without interruption. Which two configurations must the engineer apply to the switch? (Choose two answers)', 'An administrator is configuring a Cisco Catalyst switch so that it will accept management connections only from hosts in the 203.0.113.0/24 network. Other traffic passing through the switch must transit without interruption. Which two configurations must the engineer apply to the router? (Choose two answers)'],
            [59, 'Refer to the exhibit. Which prefix did router R1 learn from an EIGRP neighbor? (Choose one answer)', 'Refer to the exhibit. Which prefix did router R1 learn from internal EIGRP? (Choose one answer)'],
            [61, 'What are two advantages of a controller-based architecture instead of a traditional network architecture? (Choose two answers)', 'What are two advantages of implementing a controller-based architecture instead of a traditional network architecture? (Choose two answers)'],
            [67, 'When a WPA2-PSK WLAN is configured on the Wireless LAN Controller, what is the minimum number of characters that is required for the passphrase? (Choose one answer)', 'When a WPA2-PSK WLAN is configured in the Wireless LAN Controller, what is the minimum number of characters that is required for the passphrase? (Choose one answer)'],
            [68, 'Which wireless security protocol provides Protected Management Frames (PMF) by default? (Choose one answer)', 'Which wireless security protocol relies on Perfect Forward Secrecy? (Choose one answer)'],
            [71, 'Which WAN topology connects all remote sites to a central site and routes all inter-site traffic through the central site? (Choose one answer)', 'Which WAN topology has the highest degree of reliability? (Choose one answer)'],
            [73, 'Which threat type is caused by an authorized user intentionally or unintentionally leaking sensitive information via email? (Choose one answer)', 'Which security program element helps protect against employees unintentionally leaking sensitive information via email? (Choose one answer)'],
            [74, 'What is the purpose of a First Hop Redundancy Protocol (FHRP)? (Choose one answer)', 'What is the primary purpose of a First Hop Redundancy Protocol? (Choose one answer)'],
            [75, 'Refer to the exhibit. Traffic sourced from the loopback0 interface is initiating SSH to the host at 10.0.1.4. What is the next hop to the destination address? (Choose one answer)', 'Refer to the exhibit. Traffic sourced from the loopback0 interface is trying to connect via ssh to the host at 10.1.1.4. What is the next hop to the destination address? (Choose one answer)'],
            [77, 'How does network automation help reduce network downtime during implementation? (Choose one answer)', 'How does network automation help reduce network downtime? (Choose one answer)'],
            [78, 'What is the definition of a backdoor threat? (Choose one answer)', 'What is the definition of backdoor malware? (Choose one answer)'],
            [79, 'What is the function of the AAA accounting service? (Choose one answer)', 'What is a function of a Next-Generation IPS? (Choose one answer)'],
            [90, 'Which type of wired port is required when an AP offers multiple unique SSIDs, passes client data and management traffic across separate VLANs, and is in autonomous mode? (Choose one answer)', 'Which type of wired port is required when an AP offers one unique SSID, passes client data and management traffic, and is in autonomous mode? (Choose one answer)'],
        ];
        foreach ($titles as [$id, $old, $new]) {
            DB::table('questions')->where('id', $id)->where('title', $old)->update(['title' => $new]);
        }

        // [option id, audited text, photo text]
        $options = [
            [237, 'B. Trap', 'B. Traps'],
            [265, 'A. It allows for seamless connectivity to virtual machines (VMs).', 'A. It allows for seamless connectivity to virtual machines.'],
            [269, 'E. It provides increased centralized scalability and management options.', 'E. It provides increased scalability and management options.'],
            [283, 'A. port-based authentication', 'A. attribute-based access control'],
            [286, 'D. role-based access control', 'D. rule-based access control'],
            [303, 'A. offers agentless architecture', 'A. offers agentless deployment'],
            [304, 'B. launches job templates using version control', 'B. launches job templates using version control.'],
            [305, 'C. pushes configurations over SSH', 'C. pushes configurations to client'],
            [306, 'D. supplies proprietary daemon agents', 'D. supplies network credentials'],
            [307, 'E. uses YAML language for playbooks', 'E. uses YAML language'],
            [308, 'A. point-to-multipoint', 'A. router-on-a-stick'],
            [316, 'A. phishing', 'A. user awareness campaigns'],
            [317, 'B. insider threat', 'B. workstation screen recordings'],
            [318, 'C. man-in-the-middle', 'C. controlled internet access'],
            [319, 'D. ransomware', 'D. physical access controls'],
            [320, 'A. It uses bridge priorities to create multiple paths to a single destination.', 'A. It allows a router to use bridge priorities to create multiple loop-free paths to a single destination.'],
            [321, 'B. It protects against gateway failures by allowing Layer 3 load balancing across multiple OSPF neighbors.', 'B. It reduces routing failures by allowing Layer 3 load balancing between OSPF neighbors that have the same link metric.'],
            [322, 'C. It allows directly connected switches to share configuration information.', 'C. It allows directly connected neighbors to share configuration information.'],
            [323, 'D. It protects against default gateway failures by allowing more than one router to represent a virtual default gateway IP address.', 'D. It reduces routing failures by allowing more than one router to represent itself as the default gateway of a network.'],
            [328, 'A. to access a website by name instead of by IP address', 'A. access a website by name instead of IP address'],
            [329, 'B. to control the length of time an IP address is used by a network device', 'B. control the length of time an IP address is used by a network device'],
            [330, 'C. to reduce administrative time in managing IP address ranges for clients', 'C. reduce administration time in managing IP address ranges for clients'],
            [331, 'D. to manually control and configure IP addresses for all network devices', 'D. manually control and configure IP addresses on network devices'],
            [332, 'E. to have dynamic control over the best path to reach an IP address', 'E. dynamic control over the best path to reach an IP address'],
            [334, 'B. It increases the success rate of changes by building templates and automated testing into implementation.', 'B. It increases the success rate of network changes by building templates and testing into implementation.'],
            [335, 'C. It disables network security features during maintenance windows to speed up changes.', 'C. It disables network security features during maintenance windows to speed up changes and reduce downtime.'],
            [337, 'A. a legitimate user account compromised via social engineering', 'A. malicious code that infects a user machine and then uses that machine to send spam'],
            [338, 'B. an insecure physical entrance to a data center facility', 'B. malicious code with the main purpose of downloading other malicious code'],
            [339, 'C. malicious code that is inserted to grant unauthorized remote access to a system', 'C. malicious code that is installed onto a computer to allow access by an unauthorized user'],
            [340, 'D. a denial of service attack on the perimeter firewall', 'D. malicious program that is used to launch other malicious programs'],
            [341, 'A. It tracks and logs the resources a user accesses and the duration of the session.', 'A. makes forwarding decisions based on learned MAC addresses'],
            [342, 'B. It prompts the user for credentials to verify identity.', 'B. integrates with a RADIUS server to enforce Layer 2 device authentication rules'],
            [343, 'C. It determines the commands a user is allowed to execute.', 'C. serves as a controller within a controller-based network'],
            [344, 'D. It encrypts all network payload traffic.', 'D. correlates user activity with network events'],
            [347, 'C. High traffic is causing high latency.', 'C. High usage is causing high latency.'],
            [406, 'D. to enable normal operations to continue after a gateway failure without requiring a change in host ARP cache', 'D. to enable normal operations to continue after a member failure without requiring a change in a host ARP cache'],
        ];
        foreach ($options as [$oid, $old, $new]) {
            DB::table('options')->where('id', $oid)->where('title', $old)->update(['title' => $new]);
        }

        // Correct-answer moves for the three replaced questions whose
        // correct letter changes: [question id, audited result option,
        // photo result option, correct indices, correct option ids]
        $answers = [
            [71, 311, 310, [2], [310]],
            [73, 317, 316, [0], [316]],
            [79, 341, 344, [3], [344]],
        ];
        foreach ($answers as [$id, $oldResult, $newResult, $indices, $optionIds]) {
            DB::table('questions')
                ->where('id', $id)
                ->where('result_option_id', $oldResult)
                ->update([
                    'result_option_id' => $newResult,
                    'answer_data' => json_encode([
                        'correct_indices' => $indices,
                        'correct_option_ids' => $optionIds,
                    ]),
                ]);
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: the photo-aligned text stays.
    }
};
