<?php
/**
 * Synthetic API records shaped like the Golden Records API v2 Swagger models.
 * Names and values are invented. Replace with real (anonymised) responses
 * once a key is available, to confirm the field formats.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Fakes;

final class Fixtures {

	public static function member( array $overrides = array() ): array {
		return array_merge(
			array(
				'member_id'        => 'a1b2c3d4-0000-0000-0000-000000000001',
				'name'             => 'Jane Smith',
				'address'          => '1 Example Street, Exampletown',
				'age_group'        => 'Senior Women',
				'age_group_id'     => 'ag-0001',
				'bow_class'        => 'Recurve',
				'class_id'         => 'cl-0001',
				'coachinglevel'    => 'Level 1',
				'consent'          => true,
				'date_of_birth'    => '1990-04-01T00:00:00',
				'email'            => 'jane@example.invalid',
				'emergencycontact' => 'John Smith',
				'emergencyphone'   => '01234 567890',
				'grade_id'         => 'gr-0001',
				'joined'           => '2015-09-01T00:00:00',
				'junior'           => false,
				'member_archived'  => false,
				'membership_id'    => 'AGB123456',
				'no_age_checks'    => false,
				'no_joined_checks' => false,
				'notes'            => 'Medical note: example',
				'phone'            => '07000 000000',
			),
			$overrides
		);
	}

	public static function score( array $overrides = array() ): array {
		return array_merge(
			array(
				'record_id'          => 'sc-0001',
				'member_id'          => 'a1b2c3d4-0000-0000-0000-000000000001',
				'member_archived'    => false,
				'name'               => 'Jane Smith',
				'bow_class'          => 'Recurve',
				'class_id'           => 'cl-0001',
				'age_group'          => 'Senior Women',
				'age_group_id'       => 'ag-0001',
				'age_group_archived' => false,
				'class_archived'     => false,
				'classification'     => 'Bowman 2nd Class',
				'date_shot'          => '2026-05-17T00:00:00',
				'distances'          => array(
					array(
						'arrows'    => 'X10',
						'bow'       => 'Hoyt',
						'distance'  => '70m',
						'face'      => '122cm',
						'golds'     => 12,
						'hits'      => 72,
						'score'     => 598,
						'sightmark' => '5.2',
						'Xs'        => 4,
					),
				),
				'golds'              => 12,
				'handicap'           => 38,
				'hits'               => 72,
				'location'           => 'Club field',
				'notes'              => 'Felt unwell after the second end',
				'qualifying'         => true,
				'record_status'      => false,
				'round'              => 'WA 70m',
				'round_archived'     => false,
				'round_id'           => 'rd-0001',
				'score'              => 598,
				'scoresheets'        => array( array( 'url' => 'https://example.invalid/sheet.jpg' ) ),
				'season'             => '2026 Outdoor',
				'season_archived'    => false,
				'season_id'          => 'se-0001',
				'status'             => 'Approved',
				'type_id'            => 'ty-0001',
				'user_1'             => '',
				'user_2'             => '',
				'Xs'                 => 4,
			),
			$overrides
		);
	}

	public static function club_record( array $overrides = array() ): array {
		return array_merge(
			array(
				'age_group'          => 'Senior Women',
				'age_group_archived' => false,
				'age_group_id'       => 'ag-0001',
				'bow_class'          => 'Recurve',
				'class_archived'     => false,
				'class_id'           => 'cl-0001',
				'date_shot'          => '2025-07-12T00:00:00',
				'golds'              => 30,
				'hits'               => 72,
				'location'           => 'County Championships',
				'member_archived'    => false,
				'member_id'          => 'a1b2c3d4-0000-0000-0000-000000000001',
				'name'               => 'Jane Smith',
				'record_id'          => 'cr-0001',
				'round'              => 'WA 70m',
				'round_archived'     => false,
				'round_id'           => 'rd-0001',
				'score'              => 640,
				'status'             => 'Approved',
				'tens'               => 18,
				'type_id'            => 'ty-0001',
				'updated'            => '2025-07-13T00:00:00',
				'user_1'             => '',
				'user_2'             => '',
			),
			$overrides
		);
	}

	public static function personal_best( array $overrides = array() ): array {
		return array_merge(
			array(
				'age_group'      => 'Senior Women',
				'bow_class'      => 'Recurve',
				'change_in_rank' => '',
				'date_shot'      => '2026-05-17T00:00:00',
				'golds'          => 12,
				'hits'           => 72,
				'name'           => 'Jane Smith',
				'rank'           => 1,
				'rank_change'    => '',
				'round'          => 'WA 70m',
				'score'          => 598,
				'status'         => 'Approved',
				'tens_xs'        => 4,
				'type'           => 'Outdoor',
			),
			$overrides
		);
	}
}
