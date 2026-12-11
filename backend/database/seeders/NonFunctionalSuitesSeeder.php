<?php

namespace Database\Seeders;

use App\Models\TestCase;
use App\Models\TestSuite;
use App\Services\TestCaseSchemaValidator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NonFunctionalSuitesSeeder extends Seeder
{
    public function run(): void
    {
        $validator = app(TestCaseSchemaValidator::class);
        $existingCodeFile = TestCase::whereNotNull('code_file')->value('code_file');
        $testsRoot = $existingCodeFile ? dirname($existingCodeFile) : base_path('../automation/tests');

        $suites = [
            [
                'id' => 'SUITE-CROSS-BROWSER',
                'user_story_id' => 'US-03',
                'title' => 'Suite 2 : Tests cross-browser',
                'objective' => 'Verify DemoBlaze catalog, details, pagination, and authentication workflows across Chrome and Firefox (GeckoDriver).',
                'status' => 'approved',
                'case_count' => 7,
            ],
            [
                'id' => 'SUITE-RESPONSIVE',
                'user_story_id' => 'US-03',
                'title' => 'Suite 3 : Tests responsive design',
                'objective' => 'Verify DemoBlaze layout usability, overflow freedom, and modal accessibility across mobile, tablet, and desktop viewports.',
                'status' => 'approved',
                'case_count' => 4,
            ],
            [
                'id' => 'SUITE-PERFORMANCE-ROBUSTNESS',
                'user_story_id' => 'US-03',
                'title' => 'Suite 4 : Tests de performance et de robustesse',
                'objective' => 'Verify catalog load latency, rapid category-switching stability, details rendering, and pagination timing budgets.',
                'status' => 'approved',
                'case_count' => 4,
            ],
        ];

        $cases = [
            [
                'id' => 'TC-US03-XB-002',
                'user_story_id' => 'US-03',
                'user_story_title' => 'Explore products by category',
                'suite_id' => 'SUITE-CROSS-BROWSER',
                'title' => 'Verify Monitors category filtering across browsers',
                'objective' => 'Verify that clicking the Monitors category asynchronously updates the catalog grid across supported browsers.',
                'preconditions' => ['DemoBlaze is reachable.', 'A supported browser is configured for the test run.'],
                'test_data' => ['category' => 'Monitors', 'browsers' => 'Chrome and Firefox'],
                'steps' => [
                    ['order' => 1, 'action' => 'Open the DemoBlaze homepage and wait for initial catalog cards.'],
                    ['order' => 2, 'action' => 'Click the Monitors category link and wait for stale initial cards to refresh.'],
                    ['order' => 3, 'action' => 'Verify monitor product titles render in the updated product grid.'],
                ],
                'expected_result' => 'Monitor products are rendered dynamically without full-page errors in the configured browser.',
                'type' => 'positive',
                'design_technique' => 'Cross-browser compatibility',
                'acceptance_criterion_covered' => 'US-03 AC4 & AC6: Selecting Monitors displays relevant products without reloading the entire page.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us03_xb_002.py',
            ],
            [
                'id' => 'TC-US04-XB-001',
                'user_story_id' => 'US-04',
                'user_story_title' => 'Inspect a product before purchasing',
                'suite_id' => 'SUITE-CROSS-BROWSER',
                'title' => 'Verify product details view and Add to cart across browsers',
                'objective' => 'Verify product name, numeric price, description, image rendering, and Add to cart availability across browsers.',
                'preconditions' => ['DemoBlaze is reachable.', 'A supported browser is configured for the test run.'],
                'test_data' => ['browsers' => 'Chrome and Firefox'],
                'steps' => [
                    ['order' => 1, 'action' => 'Open the DemoBlaze homepage and select the first product card.'],
                    ['order' => 2, 'action' => 'Wait for the details view (#tbodyid h2.name, h3.price-container, #imgp img, #more-information).'],
                    ['order' => 3, 'action' => 'Verify title matches, numeric price is present, image loads (naturalWidth > 0), and Add to cart is clickable.'],
                ],
                'expected_result' => 'The product details view and Add to cart control render consistently across supported browsers.',
                'type' => 'positive',
                'design_technique' => 'Cross-browser compatibility',
                'acceptance_criterion_covered' => 'US-04 AC1-AC5: Product details view displays name, price, image, description, and Add to cart.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us04_xb_001.py',
            ],
            [
                'id' => 'TC-US01-XB-001',
                'user_story_id' => 'US-01',
                'user_story_title' => 'Create a customer account',
                'suite_id' => 'SUITE-CROSS-BROWSER',
                'title' => 'Verify Sign up and Log in modals open cleanly across browsers',
                'objective' => 'Verify that registration (#signInModal) and authentication (#logInModal) modals open with interactive inputs across browsers.',
                'preconditions' => ['DemoBlaze is reachable.', 'A supported browser is configured for the test run.'],
                'test_data' => ['browsers' => 'Chrome and Firefox'],
                'steps' => [
                    ['order' => 1, 'action' => 'Open homepage and click Sign up (#signin2).'],
                    ['order' => 2, 'action' => 'Verify #sign-username and #sign-password are visible, then close #signInModal.'],
                    ['order' => 3, 'action' => 'Click Log in (#login2) and verify #loginusername and #loginpassword are visible.'],
                ],
                'expected_result' => 'Both authentication modals and their input fields display properly in the configured browser.',
                'type' => 'positive',
                'design_technique' => 'Cross-browser compatibility',
                'acceptance_criterion_covered' => 'US-01 AC1: Registration and login dialogs expose required username and password controls.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us01_xb_001.py',
            ],
            [
                'id' => 'TC-US02-XB-001',
                'user_story_id' => 'US-02',
                'user_story_title' => 'Access an existing account',
                'suite_id' => 'SUITE-CROSS-BROWSER',
                'title' => 'Verify Log in and Log out session flow on Firefox (GeckoDriver)',
                'objective' => 'Verify customer authentication and logout state transitions in Firefox via GeckoDriver.',
                'preconditions' => ['DemoBlaze is reachable.', 'Firefox and GeckoDriver are installed on the execution host.'],
                'test_data' => ['browser' => 'Firefox (GeckoDriver)'],
                'steps' => [
                    ['order' => 1, 'action' => 'Open the homepage in Firefox and open #logInModal via #login2.'],
                    ['order' => 2, 'action' => 'Submit valid credentials from ai-service/.env and wait for #nameofuser welcome text.'],
                    ['order' => 3, 'action' => 'Click #logout2 and confirm #login2 returns in the navigation bar.'],
                ],
                'expected_result' => 'Authenticated session state and logout transition work reliably in Firefox via GeckoDriver.',
                'type' => 'positive',
                'design_technique' => 'Cross-browser compatibility',
                'acceptance_criterion_covered' => 'US-02 AC1, AC4 & AC5: Valid login updates navbar state and logout ends the session.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us02_xb_001.py',
            ],
            [
                'id' => 'TC-US03-XB-003',
                'user_story_id' => 'US-03',
                'user_story_title' => 'Explore products by category',
                'suite_id' => 'SUITE-CROSS-BROWSER',
                'title' => 'Verify Laptops filtering and Home catalog restore on Firefox (GeckoDriver)',
                'objective' => 'Verify Laptops category filtering and Home link catalog restoration in Firefox via GeckoDriver.',
                'preconditions' => ['DemoBlaze is reachable.', 'Firefox and GeckoDriver are installed on the execution host.'],
                'test_data' => ['category' => 'Laptops', 'browser' => 'Firefox (GeckoDriver)'],
                'steps' => [
                    ['order' => 1, 'action' => 'Open DemoBlaze in Firefox and click the Laptops category filter.'],
                    ['order' => 2, 'action' => 'Wait for asynchronous grid update and verify laptop models render.'],
                    ['order' => 3, 'action' => 'Click Home (#nava) and confirm the full product catalog reloads cleanly.'],
                ],
                'expected_result' => 'Laptops filtering and Home navigation restore the catalog consistently in Firefox.',
                'type' => 'positive',
                'design_technique' => 'Cross-browser compatibility',
                'acceptance_criterion_covered' => 'US-03 AC3 & AC5: Selecting Laptops filters products and Home restores the catalog.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us03_xb_003.py',
            ],
            [
                'id' => 'TC-US05-XB-001',
                'user_story_id' => 'US-05',
                'user_story_title' => 'Navigate through multiple catalog pages',
                'suite_id' => 'SUITE-CROSS-BROWSER',
                'title' => 'Verify forward catalog pagination via Next on Firefox (GeckoDriver)',
                'objective' => 'Verify clicking #next2 asynchronously displays page 2 products and #prev2 control in Firefox via GeckoDriver.',
                'preconditions' => ['DemoBlaze is reachable.', 'Firefox and GeckoDriver are installed on the execution host.'],
                'test_data' => ['browser' => 'Firefox (GeckoDriver)'],
                'steps' => [
                    ['order' => 1, 'action' => 'Open DemoBlaze in Firefox and capture initial first-page product links.'],
                    ['order' => 2, 'action' => 'Scroll to and click #next2 to paginate forward.'],
                    ['order' => 3, 'action' => 'Verify page 2 displays a distinct product set and #prev2 is visible.'],
                ],
                'expected_result' => 'Forward catalog pagination updates the product grid and reveals Previous in Firefox.',
                'type' => 'positive',
                'design_technique' => 'Cross-browser compatibility',
                'acceptance_criterion_covered' => 'US-05 AC1-AC3: Next navigation transitions to distinct subsequent products.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us05_xb_001.py',
            ],
            [
                'id' => 'TC-US03-RS-002',
                'user_story_id' => 'US-03',
                'user_story_title' => 'Explore products by category',
                'suite_id' => 'SUITE-RESPONSIVE',
                'title' => 'Verify zero horizontal overflow and visible categories across viewports',
                'objective' => 'Verify that the catalog renders Phones, Laptops, and Monitors links with scrollWidth <= clientWidth at 375px, 768px, and 1440px.',
                'preconditions' => ['DemoBlaze is reachable.'],
                'test_data' => ['viewports' => '375x844, 768x1024, 1440x1000'],
                'steps' => [
                    ['order' => 1, 'action' => 'Resize browser window to mobile (375x844), tablet (768x1024), and desktop (1440x1000).'],
                    ['order' => 2, 'action' => 'Verify Phones, Laptops, and Monitors links are visible above/alongside product cards.'],
                    ['order' => 3, 'action' => 'Check documentElement.scrollWidth <= documentElement.clientWidth at each viewport.'],
                ],
                'expected_result' => 'All category controls remain visible without horizontal page overflow at every tested viewport.',
                'type' => 'positive',
                'design_technique' => 'Responsive design',
                'acceptance_criterion_covered' => 'US-03 AC1: All catalog category controls remain usable across desktop, tablet, and mobile widths.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us03_rs_002.py',
            ],
            [
                'id' => 'TC-US04-RS-001',
                'user_story_id' => 'US-04',
                'user_story_title' => 'Inspect a product before purchasing',
                'suite_id' => 'SUITE-RESPONSIVE',
                'title' => 'Verify product details layout usability across mobile, tablet, and desktop viewports',
                'objective' => 'Verify product title, price, Add to cart button, and zero horizontal overflow on prod.html across 375px, 768px, and 1440px viewports.',
                'preconditions' => ['DemoBlaze is reachable.'],
                'test_data' => ['product_id' => 1, 'viewports' => '375x844, 768x1024, 1440x1000'],
                'steps' => [
                    ['order' => 1, 'action' => 'Resize browser window to each target viewport and navigate to prod.html?idp_=1.'],
                    ['order' => 2, 'action' => 'Verify product name, numeric price, and clickable Add to cart control render visibly.'],
                    ['order' => 3, 'action' => 'Confirm documentElement.scrollWidth <= documentElement.clientWidth.'],
                ],
                'expected_result' => 'The product details layout remains readable and interactive without horizontal overflow across viewports.',
                'type' => 'positive',
                'design_technique' => 'Responsive design',
                'acceptance_criterion_covered' => 'US-04 AC2-AC5: Product name, price, and Add to cart remain accessible across viewports.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us04_rs_001.py',
            ],
            [
                'id' => 'TC-US01-RS-001',
                'user_story_id' => 'US-01',
                'user_story_title' => 'Create a customer account',
                'suite_id' => 'SUITE-RESPONSIVE',
                'title' => 'Verify Sign up modal accessibility on mobile and tablet viewports',
                'objective' => 'Verify navbar collapse toggling and Sign up modal form usability at 375x844 and 768x1024 viewports.',
                'preconditions' => ['DemoBlaze is reachable.'],
                'test_data' => ['viewports' => '375x844, 768x1024'],
                'steps' => [
                    ['order' => 1, 'action' => 'Open homepage at mobile (375x844) and tablet (768x1024) viewports.'],
                    ['order' => 2, 'action' => 'Expand navbar toggler if collapsed, click #signin2, and wait for #sign-username and #sign-password.'],
                    ['order' => 3, 'action' => 'Verify inputs are enabled and close the modal cleanly.'],
                ],
                'expected_result' => 'The Sign up modal opens via responsive navigation and exposes enabled inputs on small screens.',
                'type' => 'positive',
                'design_technique' => 'Responsive design',
                'acceptance_criterion_covered' => 'US-01 AC1: Registration form inputs remain accessible at mobile and tablet breakpoints.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us01_rs_001.py',
            ],
            [
                'id' => 'TC-US03-PR-002',
                'user_story_id' => 'US-03',
                'user_story_title' => 'Explore products by category',
                'suite_id' => 'SUITE-PERFORMANCE-ROBUSTNESS',
                'title' => 'Verify catalog stability and response time under rapid category switching',
                'objective' => 'Verify repeated consecutive category transitions settle cleanly with exact Monitors results inside the robustness time budget.',
                'preconditions' => ['DemoBlaze is reachable.', 'ROBUSTNESS_MAX_PAGE_LOAD_SECONDS is configured.'],
                'test_data' => ['sequence' => 'Phones -> Laptops -> Monitors -> Phones -> Monitors', 'max_seconds' => 45],
                'steps' => [
                    ['order' => 1, 'action' => 'Open homepage and start performance timer.'],
                    ['order' => 2, 'action' => 'Cycle through Phones, Laptops, Monitors, Phones, and Monitors waiting for staleness_of on each switch.'],
                    ['order' => 3, 'action' => 'Verify the final Monitors grid contains exactly 2 cards and total cycle time stays within budget.'],
                ],
                'expected_result' => 'Repeated category transitions produce a clean final product grid without DOM duplication within the time budget.',
                'type' => 'positive',
                'design_technique' => 'Performance and robustness',
                'acceptance_criterion_covered' => 'US-03 AC6: Rapid category transitions remain responsive without full reload or race-condition corruption.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us03_pr_002.py',
            ],
            [
                'id' => 'TC-US04-PR-001',
                'user_story_id' => 'US-04',
                'user_story_title' => 'Inspect a product before purchasing',
                'suite_id' => 'SUITE-PERFORMANCE-ROBUSTNESS',
                'title' => 'Verify product details page and media load within budget',
                'objective' => 'Verify that opening prod.html?idp_=11 completes title, image download (naturalWidth > 0), and Add to cart readiness within budget.',
                'preconditions' => ['DemoBlaze is reachable.', 'ROBUSTNESS_MAX_PAGE_LOAD_SECONDS is configured.'],
                'test_data' => ['product_id' => 11, 'max_seconds' => 45],
                'steps' => [
                    ['order' => 1, 'action' => 'Start performance timer and open prod.html?idp_=11.'],
                    ['order' => 2, 'action' => 'Wait for product title, loaded product image, and clickable Add to cart button.'],
                    ['order' => 3, 'action' => 'Assert elapsed time does not exceed ROBUSTNESS_MAX_PAGE_LOAD_SECONDS.'],
                ],
                'expected_result' => 'Product details text, image asset, and Add to cart action become ready within the configured budget.',
                'type' => 'positive',
                'design_technique' => 'Performance and robustness',
                'acceptance_criterion_covered' => 'US-04 AC4-AC5: Product media and purchase actions load within an acceptable latency budget.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us04_pr_001.py',
            ],
            [
                'id' => 'TC-US05-PR-001',
                'user_story_id' => 'US-05',
                'user_story_title' => 'Navigate through multiple catalog pages',
                'suite_id' => 'SUITE-PERFORMANCE-ROBUSTNESS',
                'title' => 'Verify forward pagination load time within robustness budget',
                'objective' => 'Verify that clicking Next (#next2) asynchronously refreshes the second catalog page within ROBUSTNESS_MAX_PAGE_LOAD_SECONDS.',
                'preconditions' => ['DemoBlaze is reachable.', 'ROBUSTNESS_MAX_PAGE_LOAD_SECONDS is configured.'],
                'test_data' => ['max_seconds' => 45],
                'steps' => [
                    ['order' => 1, 'action' => 'Open homepage and wait for initial catalog cards and clickable #next2 button.'],
                    ['order' => 2, 'action' => 'Start timer, click #next2, and wait for card replacement and non-empty page 2 cards.'],
                    ['order' => 3, 'action' => 'Assert elapsed pagination time stays within budget.'],
                ],
                'expected_result' => 'Forward catalog pagination completes with non-empty product cards within the robustness budget.',
                'type' => 'positive',
                'design_technique' => 'Performance and robustness',
                'acceptance_criterion_covered' => 'US-05 AC2: Selecting Next loads the subsequent catalog page promptly.',
                'status' => 'approved',
                'code_file' => $testsRoot . '/test_tc_us05_pr_001.py',
            ],
        ];

        DB::transaction(function () use ($suites, $cases, $validator, $testsRoot): void {
            foreach ($suites as $suiteData) {
                TestSuite::updateOrCreate(['id' => $suiteData['id']], $suiteData);
            }

            foreach ($cases as $caseData) {
                $errors = $validator->validate($caseData);
                if (! empty($errors)) {
                    throw new RuntimeException('Schema error for ' . $caseData['id'] . ': ' . implode('; ', $errors));
                }

                TestCase::updateOrCreate(
                    ['id' => $caseData['id']],
                    array_merge($caseData, [
                        'code_generated_at' => now(),
                    ])
                );
            }

            // Re-assign existing cross-browser, responsive, and performance smoke checks into their dedicated suites
            TestCase::where('id', 'TC-US03-XB-001')->update(['suite_id' => 'SUITE-CROSS-BROWSER']);
            TestCase::where('id', 'TC-US03-RS-001')->update(['suite_id' => 'SUITE-RESPONSIVE']);
            TestCase::where('id', 'TC-US03-PR-001')->update(['suite_id' => 'SUITE-PERFORMANCE-ROBUSTNESS']);

            // Update SUITE-US-03 count accurately to match remaining functional US-03 cases
            $us03Count = TestCase::where('suite_id', 'SUITE-US-03')->count();
            TestSuite::where('id', 'SUITE-US-03')->update(['case_count' => $us03Count]);
        });
    }
}
