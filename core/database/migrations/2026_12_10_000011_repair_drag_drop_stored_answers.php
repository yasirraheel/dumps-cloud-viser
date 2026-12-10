<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Repair stored Drag & Drop answers after migration 000010,
 * 2026-12-10. Renaming the Drag & Drop targets and items to the
 * source-photo texts invalidated placements saved under the old
 * names: this site re-scores every attempt live against the
 * current question data (history, result view and the runner's
 * live score), so attempts answered before 000010 suddenly
 * scored near zero even though the pairings were right.
 *
 * This migration translates every stored placement for the
 * affected questions from the old names to the new ones, in both
 * places placements live: exam_answers.answer_data (submitted
 * attempts) and attend_exams.session_answer_data (in-progress
 * attempts). The translation tables were verified question by
 * question: a perfect answer under the old data translates to
 * exactly the perfect answer under the new data, including the
 * two questions whose items and targets swapped sides (211,
 * 215). Placements that already use the new names are left
 * untouched, placements referencing content that no longer
 * exists (the invented items "127", "2172", "write memory" and
 * question 223's removed MFA slot) are dropped, and the
 * migration is idempotent.
 */
return new class extends Migration {
    public function up(): void
    {
        $spec = json_decode(self::specJson(), true);
        $questionIds = array_map('intval', array_keys($spec));

        $translate = function (array $placements, array $map): array {
            $out = [];
            foreach ($placements as $key => $value) {
                if (!is_scalar($key) || !is_scalar($value)) {
                    continue;
                }
                $key = (string) $key;
                $value = (string) $value;
                if (!empty($map['swapped'])) {
                    $newKey = $map['value_to_target'][$value] ?? null;
                    $newValue = $map['key_to_item'][$key] ?? null;
                    if ($newKey === null && in_array($value, $map['new_items'], true) && in_array($key, $map['new_targets'], true)) {
                        $newKey = $key;
                        $newValue = $value;
                    }
                    if ($newKey === null || $newValue === null) {
                        continue;
                    }
                    $out[$newKey] = $newValue;
                    continue;
                }
                if (in_array($key, $map['drop_targets'] ?? [], true) || in_array($value, $map['drop_items'] ?? [], true)) {
                    continue;
                }
                $out[$map['target_map'][$key] ?? $key] = $map['item_map'][$value] ?? $value;
            }
            return $out;
        };

        foreach (DB::table('exam_answers')->whereIn('question_id', $questionIds)->whereNotNull('answer_data')->cursor() as $row) {
            $data = json_decode((string) $row->answer_data, true);
            if (!is_array($data) || $data === []) {
                continue;
            }
            $translated = $translate($data, $spec[(string) $row->question_id]);
            if ($translated != $data) {
                DB::table('exam_answers')->where('id', $row->id)->update([
                    'answer_data' => json_encode($translated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }
        }

        foreach (DB::table('attend_exams')->whereNotNull('session_answer_data')->cursor() as $attempt) {
            $session = json_decode((string) $attempt->session_answer_data, true);
            if (!is_array($session) || $session === []) {
                continue;
            }
            $changed = false;
            foreach ($session as $questionId => $placements) {
                if (!isset($spec[(string) $questionId]) || !is_array($placements)) {
                    continue;
                }
                $translated = $translate($placements, $spec[(string) $questionId]);
                if ($translated != $placements) {
                    $session[$questionId] = $translated;
                    $changed = true;
                }
            }
            if ($changed) {
                DB::table('attend_exams')->where('id', $attempt->id)->update([
                    'session_answer_data' => json_encode($session, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: the translated placements stay.
    }

    private static function specJson(): string
    {
        return <<<'JSON'
{
    "211": {
        "swapped": true,
        "value_to_target": {
            "disable the Dynamic Trunking Protocol (DTP)": "disable the Dynamic Trunking Protocol",
            "configure the DHCP snooping feature and DAI": "configure the DHCP snooping feature",
            "configure the native VLAN with a dedicated nondefault VLAN ID": "configure the native VLAN with a nondefault VLAN ID"
        },
        "key_to_item": {
            "Man-in-the-Middle / DHCP Spoofing Attack": "man-in-the-middle spoofing attack",
            "Switch-Spoofing VLAN-Hopping Attack": "switch-spoofing VLAN-hopping attack",
            "802.1Q Double-Tagging VLAN-Hopping Attack": "802.1Q double-tagging VLAN-hopping attack"
        },
        "new_targets": [
            "disable the Dynamic Trunking Protocol",
            "configure the DHCP snooping feature",
            "configure the native VLAN with a nondefault VLAN ID"
        ],
        "new_items": [
            "802.1Q double-tagging VLAN-hopping attack",
            "switch-spoofing VLAN-hopping attack",
            "man-in-the-middle spoofing attack"
        ]
    },
    "213": {
        "target_map": {},
        "item_map": {
            "transmits and receives radio frequency (RF) signals": "transmits and receives radio signals",
            "uses templates to implement centralized QoS configuration": "uses templates to implement QoS configuration"
        },
        "new_targets": [
            "Access Point 1",
            "Access Point 2",
            "Wireless LAN Controller 1",
            "Wireless LAN Controller 2"
        ],
        "new_items": [
            "uses templates to implement QoS configuration",
            "transmits and receives radio signals",
            "requires a special adapter for PoE",
            "supplies user connection data within a device group",
            "configurable as a workgroup bridge"
        ]
    },
    "214": {
        "target_map": {
            "Copper Cable 1": "copper 1",
            "Copper Cable 2": "copper 2",
            "Single-mode Fiber 1": "single-mode fiber 1",
            "Single-mode Fiber 2": "single-mode fiber 2"
        },
        "item_map": {
            "comprised of shielded and unshielded twisted pairs (STP/UTP)": "comprised of shielded and unshielded twisted pairs",
            "is affected by electromagnetic interference (EMI)": "is affected by electrical and magnetic interference",
            "uses a single wavelength of light over long distances": "uses a single wavelength of light"
        },
        "new_targets": [
            "copper 1",
            "copper 2",
            "single-mode fiber 1",
            "single-mode fiber 2"
        ],
        "new_items": [
            "comprised of shielded and unshielded twisted pairs",
            "comprised of insulated glass strands",
            "is affected by electrical and magnetic interference",
            "uses a single wavelength of light"
        ]
    },
    "215": {
        "swapped": true,
        "value_to_target": {
            "verifies user identity with credentials": "authentication",
            "determines access rights and permitted commands": "authorization",
            "tracks user resource usage and session duration": "accounting"
        },
        "key_to_item": {
            "Authentication": "verifies identity",
            "Authorization": "verifies access rights",
            "Accounting": "tracks activity"
        },
        "new_targets": [
            "accounting",
            "authentication",
            "authorization"
        ],
        "new_items": [
            "tracks activity",
            "verifies access rights",
            "verifies identity"
        ]
    },
    "216": {
        "target_map": {
            "Prefix Length": "Prefix",
            "Administrative Distance (AD)": "AD",
            "Metric / Cost": "Metric/Cost"
        },
        "item_map": {},
        "drop_items": [
            "127",
            "2172"
        ],
        "new_targets": [
            "Prefix",
            "AD",
            "Metric/Cost"
        ],
        "new_items": [
            "/28",
            "/29",
            "40",
            "90",
            "30",
            "/27",
            "110"
        ]
    },
    "219": {
        "target_map": {
            "Copper Cable 1": "Copper 1",
            "Copper Cable 2": "Copper 2",
            "Multi-mode Fiber 1": "Multi-mode fiber 1",
            "Multi-mode Fiber 2": "Multi-mode fiber 2"
        },
        "item_map": {},
        "new_targets": [
            "Copper 1",
            "Copper 2",
            "Multi-mode fiber 1",
            "Multi-mode fiber 2"
        ],
        "new_items": [
            "supplies conduit for PoE implementations",
            "used for high-throughput over short distances",
            "transmits signals using pulses of light",
            "transmits data in the form of electronic signals"
        ]
    },
    "220": {
        "target_map": {},
        "item_map": {
            "delays data transmission if congestion is detected (flow control)": "delays data transmission if congestion is detected",
            "checks for errors and guarantees reception via retransmissions": "checks for errors and guarantees reception"
        },
        "new_targets": [
            "TCP 1",
            "TCP 2",
            "TCP 3",
            "UDP 1",
            "UDP 2",
            "UDP 3"
        ],
        "new_items": [
            "delays data transmission if congestion is detected",
            "able to send data without requiring an established connection beforehand",
            "packets sent independently and received in no fixed order",
            "checks for errors and guarantees reception",
            "client confirms data delivery from the server",
            "supports broadcast and multicast traffic"
        ]
    },
    "221": {
        "target_map": {
            "First Command": "first",
            "Second Command": "second",
            "Third Command": "third",
            "Fourth Command": "fourth"
        },
        "item_map": {
            "enable secret c1sc0@123": "enable secret sh!f@4s"
        },
        "drop_items": [
            "write memory"
        ],
        "new_targets": [
            "first",
            "second",
            "third",
            "fourth"
        ],
        "new_items": [
            "configure terminal",
            "enable",
            "enable secret sh!f@4s",
            "exit",
            "line vty 0 4"
        ]
    },
    "223": {
        "target_map": {
            "Biometrics 1": "Biometrics",
            "Biometrics 2": "Biometrics.",
            "Digital Certificates 1": "Certificates",
            "Digital Certificates 2": "Certificates."
        },
        "item_map": {
            "may use a fingerprint reader or facial recognition to authenticate users": "may use a fingerprint reader to authenticate users",
            "relies on a 'something you are' authentication paradigm": "relies on a “something you are” paradigm",
            "supports enterprise, third-party, and public PKI trust models": "supports enterprise, third party, and public options",
            "issuer may revoke the digital credential using CRL / OCSP": "issuer may revoke the digital credential",
            "requires two or more authentication factors to verify identity": "requires two or more authentication methods to verify a user’s identity"
        },
        "drop_targets": [
            "Multifactor Authentication (MFA)"
        ],
        "new_targets": [
            "Biometrics",
            "Biometrics.",
            "Certificates",
            "Certificates."
        ],
        "new_items": [
            "may use a fingerprint reader to authenticate users",
            "relies on a “something you are” paradigm",
            "requires two or more authentication methods to verify a user’s identity",
            "supports enterprise, third party, and public options",
            "issuer may revoke the digital credential"
        ]
    },
    "224": {
        "target_map": {
            "TCP 1": "TCP1",
            "TCP 2": "TCP2",
            "TCP 3": "TCP3",
            "UDP 1": "UDP1",
            "UDP 2": "UDP2"
        },
        "item_map": {},
        "new_targets": [
            "TCP1",
            "TCP2",
            "TCP3",
            "UDP1",
            "UDP2"
        ],
        "new_items": [
            "capable of sending multicast transmissions",
            "transmits live and real-time data",
            "controls connections between sender and receiver",
            "guarantees packet delivery",
            "optimizes transmission rates to receiver",
            "uses stateful packet inspection"
        ]
    },
    "226": {
        "target_map": {
            "Authorization 1": "Authorization",
            "Authorization 2": "Authorization.",
            "Authentication 1": "Authentication",
            "Authentication 2": "Authentication."
        },
        "item_map": {
            "It limits which CLI commands a user can execute.": "It limits which CLI commands a user can use.",
            "It logs all executed commands for audit tracking.": "It logs the commands entered by an administrator.",
            "It uses a RADIUS server to allow initial user access.": "It uses a RADIUS server to allow user access.",
            "It verifies the user identity before granting access to the device.": "It verifies the user before granting access to the device."
        },
        "new_targets": [
            "Authentication",
            "Authentication.",
            "Authorization",
            "Authorization."
        ],
        "new_items": [
            "It determines what resources or commands a user or group can access.",
            "It uses a RADIUS server to allow user access.",
            "It limits which CLI commands a user can use.",
            "It logs the commands entered by an administrator.",
            "It verifies the user before granting access to the device."
        ]
    },
    "227": {
        "target_map": {},
        "item_map": {
            "uses UDP port 1812/1813": "uses UDP",
            "uses TCP port 49": "uses TCP",
            "separates all three AAA operations (Authentication, Authorization, Accounting)": "separates all three AAA operations"
        },
        "new_targets": [
            "RADIUS 1",
            "RADIUS 2",
            "RADIUS 3",
            "TACACS+ 1",
            "TACACS+ 2",
            "TACACS+ 3"
        ],
        "new_items": [
            "encrypts only the password when it sends an access request",
            "encrypts the entire body of the access-request packet",
            "separates all three AAA operations",
            "combines authentication and authorization",
            "uses TCP",
            "uses UDP"
        ]
    },
    "228": {
        "target_map": {
            "Copper Cable 1": "copper",
            "Copper Cable 2": "copper.",
            "Single-mode Fiber 1": "single-mode fiber",
            "Single-mode Fiber 2": "single-mode fiber."
        },
        "item_map": {
            "contains a conductor, bedding, and outer sheathing": "contains a conductor, bedding, and sheathing",
            "transmits signals using laser pulses of light": "transmits signals using pulses of light",
            "has minimal light reflection as signal travels down the core": "has minimal light reflection as the signal travels down the core"
        },
        "new_targets": [
            "copper",
            "copper.",
            "single-mode fiber",
            "single-mode fiber."
        ],
        "new_items": [
            "contains a conductor, bedding, and sheathing",
            "has minimal light reflection as the signal travels down the core",
            "comprised of shielded or unshielded twisted pairs",
            "transmits signals using pulses of light"
        ]
    },
    "229": {
        "target_map": {
            "Traffic Shaping": "shaping",
            "Traffic Policing": "policing",
            "Best Effort Queue": "best effort",
            "Priority Queue (LLQ)": "priority queue"
        },
        "item_map": {
            "video streaming traffic": "video traffic",
            "VoIP voice traffic": "VoIP traffic"
        },
        "new_targets": [
            "best effort",
            "policing",
            "priority queue",
            "shaping"
        ],
        "new_items": [
            "database synchronization traffic",
            "standard Web browsing traffic",
            "video traffic",
            "VoIP traffic"
        ]
    },
    "230": {
        "target_map": {
            "Accounting 1": "Accounting.",
            "Accounting 2": "Accounting",
            "Authorization 1": "Authorization",
            "Authorization 2": "Authorization."
        },
        "item_map": {
            "It records the duration of each user connection.": "It records the duration of each connection.",
            "It supports user access reporting and auditing.": "It supports User Access Reporting.",
            "It verifies identity via biometric scanning.": "It performs user validation via TACACS+."
        },
        "new_targets": [
            "Accounting",
            "Accounting.",
            "Authorization",
            "Authorization."
        ],
        "new_items": [
            "It grants access to network assets, such as FTP servers.",
            "It restricts the CLI commands that a user is able to perform.",
            "It performs user validation via TACACS+.",
            "It records the duration of each connection.",
            "It supports User Access Reporting."
        ]
    },
    "231": {
        "target_map": {
            "Step 1": "1",
            "Step 2": "2",
            "Step 3": "3",
            "Step 4": "4"
        },
        "item_map": {},
        "new_targets": [
            "1",
            "2",
            "3",
            "4"
        ],
        "new_items": [
            "switchport mode access",
            "switchport port-security",
            "switchport port-security mac-address sticky",
            "switchport port-security maximum 2",
            "switchport port-security violation shutdown"
        ]
    },
    "247": {
        "target_map": {
            "Copper Cable 1": "Copper 1",
            "Copper Cable 2": "Copper 2",
            "Multi-mode Fiber 1": "Multi-mode fiber 1",
            "Multi-mode Fiber 2": "Multi-mode fiber 2"
        },
        "item_map": {},
        "new_targets": [
            "Copper 1",
            "Copper 2",
            "Multi-mode fiber 1",
            "Multi-mode fiber 2"
        ],
        "new_items": [
            "supplies conduit for PoE implementations",
            "used for high-throughput over short distances",
            "transmits signals using pulses of light",
            "transmits data in the form of electronic signals"
        ]
    },
    "248": {
        "target_map": {
            "Copper Cable 1": "copper",
            "Copper Cable 2": "copper.",
            "Single-mode Fiber 1": "single-mode fiber",
            "Single-mode Fiber 2": "single-mode fiber."
        },
        "item_map": {
            "contains a conductor, bedding, and outer sheathing": "contains a conductor, bedding, and sheathing",
            "transmits signals using laser pulses of light": "transmits signals using pulses of light",
            "has minimal light reflection as signal travels down the core": "has minimal light reflection as the signal travels down the core"
        },
        "new_targets": [
            "copper",
            "copper.",
            "single-mode fiber",
            "single-mode fiber."
        ],
        "new_items": [
            "contains a conductor, bedding, and sheathing",
            "has minimal light reflection as the signal travels down the core",
            "comprised of shielded or unshielded twisted pairs",
            "transmits signals using pulses of light"
        ]
    }
}
JSON;
    }
};
