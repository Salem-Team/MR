<?php

namespace Tests\Feature\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

class LeaveOverlapDetectionPropertyTest extends TestCase
{
    protected $user;

    protected $otherUser;

    protected $leaveType;

    protected $department;

    protected $designation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::factory()->create();
        $this->designation = Designation::factory()->create();

        $this->user = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        $this->otherUser = User::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'status' => 'active',
        ]);

        $this->leaveType = LeaveType::factory()->create([
            'name' => 'Annual Leave',
            'max_days_per_year' => 30,
            'is_paid' => true,
            'requires_approval' => true,
            'is_carry_forward' => true,
            'is_active' => true,
        ]);
    }

    public function test_leave_overlap_detection_property()
    {
        $iterations = 100;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                Leave::truncate();

                // Generate random date ranges for existing leave
                $baseDate = Carbon::now()->addDays(rand(30, 365));
                $existingStart = $baseDate->copy();
                $existingEnd = $existingStart->copy()->addDays(rand(1, 10));

                // Create existing approved leave
                $existingLeave = Leave::create([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $existingStart,
                    'end_date' => $existingEnd,
                    'total_days' => $existingStart->diffInDays($existingEnd) + 1,
                    'reason' => 'Existing leave',
                    'status' => 'approved',
                ]);

                // Test different overlap scenarios
                $scenarios = $this->generateOverlapScenarios($existingStart, $existingEnd);

                foreach ($scenarios as $scenario) {
                    $newLeave = new Leave([
                        'user_id' => $scenario['user_id'],
                        'leave_type_id' => $this->leaveType->id,
                        'start_date' => $scenario['start_date'],
                        'end_date' => $scenario['end_date'],
                        'total_days' => $scenario['start_date']->diffInDays($scenario['end_date']) + 1,
                        'reason' => 'New leave request',
                        'status' => 'pending',
                    ]);

                    $hasOverlap = $newLeave->hasOverlapWithExistingLeaves();
                    $expectedOverlap = $scenario['should_overlap'];

                    if ($hasOverlap !== $expectedOverlap) {
                        $failures[] = [
                            'iteration' => $i + 1,
                            'scenario' => $scenario['description'],
                            'existing_leave' => [
                                'start' => $existingStart->format('Y-m-d'),
                                'end' => $existingEnd->format('Y-m-d'),
                                'user_id' => $this->user->id,
                            ],
                            'new_leave' => [
                                'start' => $scenario['start_date']->format('Y-m-d'),
                                'end' => $scenario['end_date']->format('Y-m-d'),
                                'user_id' => $scenario['user_id'],
                            ],
                            'expected_overlap' => $expectedOverlap,
                            'actual_overlap' => $hasOverlap,
                        ];
                    }
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during overlap detection',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave overlap detection property failed in '.count($failures)." cases:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave overlap detection property passed for $iterations iterations");
    }

    public function test_multiple_leaves_overlap_detection_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                Leave::truncate();

                // Create multiple existing leaves for the same user
                $baseDate = Carbon::now()->addDays(rand(30, 200));
                $existingLeaves = [];

                // Create 2-4 existing leaves with gaps between them
                $numLeaves = rand(2, 4);
                $currentDate = $baseDate->copy();

                for ($j = 0; $j < $numLeaves; $j++) {
                    $leaveStart = $currentDate->copy();
                    $leaveEnd = $leaveStart->copy()->addDays(rand(2, 5));

                    $existingLeaves[] = Leave::create([
                        'user_id' => $this->user->id,
                        'leave_type_id' => $this->leaveType->id,
                        'start_date' => $leaveStart,
                        'end_date' => $leaveEnd,
                        'total_days' => $leaveStart->diffInDays($leaveEnd) + 1,
                        'reason' => "Existing leave $j",
                        'status' => 'approved',
                    ]);

                    // Move to next leave with a gap
                    $currentDate = $leaveEnd->copy()->addDays(rand(3, 10));
                }

                // Test new leave that should overlap with one of the existing leaves
                $targetLeave = $existingLeaves[array_rand($existingLeaves)];
                $overlapStart = $targetLeave->start_date->copy()->addDays(1);
                $overlapEnd = $targetLeave->end_date->copy()->addDays(1);

                $newLeave = new Leave([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $overlapStart,
                    'end_date' => $overlapEnd,
                    'total_days' => $overlapStart->diffInDays($overlapEnd) + 1,
                    'reason' => 'Overlapping leave',
                    'status' => 'pending',
                ]);

                $hasOverlap = $newLeave->hasOverlapWithExistingLeaves();

                if (! $hasOverlap) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => 'Failed to detect overlap with multiple existing leaves',
                        'existing_leaves' => array_map(function ($leave) {
                            return [
                                'start' => $leave->start_date->format('Y-m-d'),
                                'end' => $leave->end_date->format('Y-m-d'),
                            ];
                        }, $existingLeaves),
                        'new_leave' => [
                            'start' => $overlapStart->format('Y-m-d'),
                            'end' => $overlapEnd->format('Y-m-d'),
                        ],
                        'target_leave' => [
                            'start' => $targetLeave->start_date->format('Y-m-d'),
                            'end' => $targetLeave->end_date->format('Y-m-d'),
                        ],
                    ];
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during multiple leaves overlap detection',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Multiple leaves overlap detection property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Multiple leaves overlap detection property passed for $iterations iterations");
    }

    public function test_leave_status_overlap_detection_property()
    {
        $iterations = 50;
        $failures = [];

        for ($i = 0; $i < $iterations; $i++) {
            try {
                // Clean up previous test data
                Leave::truncate();

                $baseDate = Carbon::now()->addDays(rand(30, 100));
                $startDate = $baseDate->copy();
                $endDate = $startDate->copy()->addDays(rand(3, 7));

                // Test different statuses
                $statuses = ['pending', 'rejected', 'cancelled'];
                $testStatus = $statuses[array_rand($statuses)];

                // Create existing leave with non-approved status
                Leave::create([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'total_days' => $startDate->diffInDays($endDate) + 1,
                    'reason' => 'Existing non-approved leave',
                    'status' => $testStatus,
                ]);

                // Create new leave that overlaps with the non-approved leave
                $newLeave = new Leave([
                    'user_id' => $this->user->id,
                    'leave_type_id' => $this->leaveType->id,
                    'start_date' => $startDate->copy()->addDay(),
                    'end_date' => $endDate->copy()->addDay(),
                    'total_days' => $startDate->diffInDays($endDate) + 1,
                    'reason' => 'New leave request',
                    'status' => 'pending',
                ]);

                $hasOverlap = $newLeave->hasOverlapWithExistingLeaves();

                // Should not have overlap because existing leave is not approved
                if ($hasOverlap) {
                    $failures[] = [
                        'iteration' => $i + 1,
                        'error' => "Detected overlap with $testStatus leave (should only check approved leaves)",
                        'existing_status' => $testStatus,
                        'existing_leave' => [
                            'start' => $startDate->format('Y-m-d'),
                            'end' => $endDate->format('Y-m-d'),
                        ],
                        'new_leave' => [
                            'start' => $startDate->copy()->addDay()->format('Y-m-d'),
                            'end' => $endDate->copy()->addDay()->format('Y-m-d'),
                        ],
                    ];
                }

            } catch (\Exception $e) {
                $failures[] = [
                    'iteration' => $i + 1,
                    'error' => 'Exception during status overlap detection',
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if (! empty($failures)) {
            $this->fail(
                'Leave status overlap detection property failed in '.count($failures)."/$iterations iterations:\n".
                json_encode($failures, JSON_PRETTY_PRINT)
            );
        }

        $this->assertTrue(true, "Leave status overlap detection property passed for $iterations iterations");
    }

    /**
     * Generate different overlap scenarios for testing
     */
    private function generateOverlapScenarios(Carbon $existingStart, Carbon $existingEnd): array
    {
        return [
            // Same user scenarios
            [
                'description' => 'Complete overlap - same dates',
                'user_id' => $this->user->id,
                'start_date' => $existingStart->copy(),
                'end_date' => $existingEnd->copy(),
                'should_overlap' => true,
            ],
            [
                'description' => 'Partial overlap - starts before, ends during',
                'user_id' => $this->user->id,
                'start_date' => $existingStart->copy()->subDays(2),
                'end_date' => $existingStart->copy()->addDays(2),
                'should_overlap' => true,
            ],
            [
                'description' => 'Partial overlap - starts during, ends after',
                'user_id' => $this->user->id,
                'start_date' => $existingEnd->copy()->subDays(2),
                'end_date' => $existingEnd->copy()->addDays(2),
                'should_overlap' => true,
            ],
            [
                'description' => 'Complete containment - new leave contains existing',
                'user_id' => $this->user->id,
                'start_date' => $existingStart->copy()->subDays(2),
                'end_date' => $existingEnd->copy()->addDays(2),
                'should_overlap' => true,
            ],
            [
                'description' => 'Complete containment - existing contains new',
                'user_id' => $this->user->id,
                'start_date' => $existingStart->copy()->addDays(1),
                'end_date' => $existingEnd->copy()->subDays(1),
                'should_overlap' => true,
            ],
            [
                'description' => 'Adjacent - ends day before existing starts',
                'user_id' => $this->user->id,
                'start_date' => $existingStart->copy()->subDays(3),
                'end_date' => $existingStart->copy()->subDay(),
                'should_overlap' => false,
            ],
            [
                'description' => 'Adjacent - starts day after existing ends',
                'user_id' => $this->user->id,
                'start_date' => $existingEnd->copy()->addDay(),
                'end_date' => $existingEnd->copy()->addDays(3),
                'should_overlap' => false,
            ],
            [
                'description' => 'Completely before existing',
                'user_id' => $this->user->id,
                'start_date' => $existingStart->copy()->subDays(10),
                'end_date' => $existingStart->copy()->subDays(5),
                'should_overlap' => false,
            ],
            [
                'description' => 'Completely after existing',
                'user_id' => $this->user->id,
                'start_date' => $existingEnd->copy()->addDays(5),
                'end_date' => $existingEnd->copy()->addDays(10),
                'should_overlap' => false,
            ],
            // Different user scenarios (should never overlap)
            [
                'description' => 'Different user - same dates',
                'user_id' => $this->otherUser->id,
                'start_date' => $existingStart->copy(),
                'end_date' => $existingEnd->copy(),
                'should_overlap' => false,
            ],
            [
                'description' => 'Different user - overlapping dates',
                'user_id' => $this->otherUser->id,
                'start_date' => $existingStart->copy()->subDay(),
                'end_date' => $existingEnd->copy()->addDay(),
                'should_overlap' => false,
            ],
        ];
    }
}
