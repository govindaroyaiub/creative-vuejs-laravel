<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Designation;
use App\Models\Route;
use App\Models\Client;
use App\Models\ColorPalette;
use App\Models\BannerSize;
use App\Models\VideoSize;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Themes: nine Sanzo Wada combinations (ids 1-9 on a fresh database).
        $this->call(WadaPalettesSeeder::class);

        $clients = [
            [
                'name' => 'Planet Nine',
                'website' => 'https://www.planetnine.com',
                'preview_url' => 'https://preview.creative-planetnine.com',
                'logo' => '1759917729_P9 Logo 350X180.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'Deka Mart',
                'website' => 'https://dekamart.nl',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766580885_Deka Markt.png',
                'color_palette_id' => 6
            ],
            [
                'name' => 'DIRK',
                'website' => 'https://dirk.nl',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766580858_Dirk.png',
                'color_palette_id' => 6
            ],
            [
                'name' => 'CMN',
                'website' => 'https://www.creativemedianetwork.com/',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568256_Cmn.png',
                'color_palette_id' => 2
            ],
            [
                'name' => 'Talpa NetWork',
                'website' => 'https://talpanetwork.com',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568268_Talpa Network.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'Ruks Meseum',
                'website' => 'https://www.rijksmuseum.nl/nl',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568211_Riks Museum.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'Paradiso Films',
                'website' => 'https://paradisofilms.nl/',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568220_Paradiso.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'Cherry Pickers',
                'website' => 'https://cherrypickers.nl/',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766563344_Cherry pickers Logo.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'Stroom',
                'website' => 'https://www.stroom.nl/',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568238_Stroom.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'Imagine Films',
                'website' => 'https://imaginefilm.be/fr/',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568245_Imagine Films.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'Film Inc',
                'website' => 'https://www.google.com',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568251_Film inc.png',
                'color_palette_id' => 5
            ],
            [
                'name' => 'De Bijenkorf',
                'website' => 'https://www.debijenkorf.nl/',
                'preview_url' => 'https://creative.planetnine.com',
                'logo' => '1766568262_De bijenkorf.png',
                'color_palette_id' => 5
            ]
        ];

        foreach ($clients as $client) {
            Client::create([
                'name' => $client['name'],
                'website' => $client['website'],
                'preview_url' => $client['preview_url'],
                'logo' => $client['logo'],
                'color_palette_id' => $client['color_palette_id'],
            ]);
        }

        $designations = [
            'Developer',
            'Project Manager',
            'Designer',
            'Quality Assurance',
            'Data Scientist',
            'Office Staff',
            'Client'
        ];

        foreach ($designations as $designation) {
            Designation::create([
                'name' => $designation,
            ]);
        }

        $users = [
            [
                'name' => 'Govinda Roy',
                'email' => 'govinda@planetnine.com',
                'password' => Hash::make('password'),
                'role' => 'super_admin',
                'designation' => 1,
                'permissions' => ['*'],
                'client_id' => 1,
            ],
        ];

        foreach ($users as $user) {
            User::create([
                'name' => $user['name'],
                'email' => $user['email'],
                'password' => $user['password'],
                'role' => $user['role'],
                'designation' => $user['designation'],
                'permissions' => $user['permissions'],
                'client_id' => $user['client_id'],
            ]);
        }

        $routes = [
            ['title' => 'Dashboard', 'href' => '/dashboard'],
            ['title' => 'Tasks', 'href' => '/tasks'],
            ['title' => 'Previews', 'href' => '/previews'],
            ['title' => 'Color Palettes', 'href' => '/color-palettes'],
            ['title' => 'Clients', 'href' => '/clients'],
            ['title' => 'Banner Sizes', 'href' => '/banner-sizes'],
            ['title' => 'Video Sizes', 'href' => '/video-sizes'],
            ['title' => 'Bills', 'href' => '/bills'],
            ['title' => 'File Transfers', 'href' => '/file-transfers'],
            ['title' => 'Media Library', 'href' => '/medias'],
            ['title' => 'Tetris', 'href' => '/play/tetris'],
            ['title' => 'Templates', 'href' => '/templates'],
            ['title' => 'Access Manager', 'href' => '/user-managements'],
            ['title' => 'Change Password', 'href' => '/change-password'],
            ['title' => 'Activity Logs', 'href' => '/activity-logs'],
            ['title' => 'Server Management', 'href' => '/cache-management'],
            ['title' => 'Documentation', 'href' => '/documentations'],
            ['title' => 'Notifications', 'href' => '/notifications'],
            ['title' => 'Reporting', 'href' => '/reporting'],
            ['title' => 'Pulse', 'href' => '/pulse'],
            ['title' => 'Registration', 'href' => '/welcome-to-planetnine/register'],
            ['title' => 'Tour Guide', 'href' => '/preview-tour-guide'],
            ['title' => 'Support Tickets', 'href' => '/support-tickets'],
        ];

        foreach ($routes as $route) {
            Route::create($route);
        }

        $bannerSizes = [
            ['width' => '120', 'height' => '240'],
            ['width' => '120', 'height' => '600'],
            ['width' => '160', 'height' => '600'],
            ['width' => '180', 'height' => '150'],
            ['width' => '200', 'height' => '200'],
            ['width' => '212', 'height' => '177'],
            ['width' => '234', 'height' => '60'],
            ['width' => '250', 'height' => '250'],
            ['width' => '262', 'height' => '184'],
            ['width' => '300', 'height' => '600'],
            ['width' => '300', 'height' => '120'],
            ['width' => '300', 'height' => '50'],
            ['width' => '300', 'height' => '60'],
            ['width' => '300', 'height' => '250'],
            ['width' => '305', 'height' => '325'],
            ['width' => '306', 'height' => '230'],
            ['width' => '306', 'height' => '325'],
            ['width' => '320', 'height' => '240'],
            ['width' => '320', 'height' => '50'],
            ['width' => '320', 'height' => '100'],
            ['width' => '320', 'height' => '480'],
            ['width' => '336', 'height' => '280'],
            ['width' => '468', 'height' => '60'],
            ['width' => '500', 'height' => '500'],
            ['width' => '580', 'height' => '400'],
            ['width' => '600', 'height' => '100'],
            ['width' => '600', 'height' => '700'],
            ['width' => '728', 'height' => '90'],
            ['width' => '768', 'height' => '1024'],
            ['width' => '960', 'height' => '300'],
            ['width' => '970', 'height' => '500'],
            ['width' => '970', 'height' => '250'],
            ['width' => '970', 'height' => '90'],
            ['width' => '1024', 'height' => '768'],
            ['width' => '1080', 'height' => '1080'],
            ['width' => '1115', 'height' => '300'],
            ['width' => '1272', 'height' => '328'],
        ];

        foreach ($bannerSizes as $size) {
            BannerSize::create($size);
        }

        $videoSizes = [
            [
                'name' => '3840x2160',
                'width' => '3840',
                'height' => '2160',
            ],
            [
                'name' => '2160x3840',
                'width' => '2160',
                'height' => '3840',
            ],
            [
                'name' => '1920x1080',
                'width' => '1920',
                'height' => '1080',
            ],
            [
                'name' => '1440x1080',
                'width' => '1440',
                'height' => '1080',
            ],
            [
                'name' => '1280x720',
                'width' => '1280',
                'height' => '720',
            ],
            [
                'name' => '1080x1080',
                'width' => '1080',
                'height' => '1080',
            ],
            [
                'name' => '1080x1920',
                'width' => '1080',
                'height' => '1920',
            ],
            [
                'name' => '1080x1350',
                'width' => '1080',
                'height' => '1350',
            ],
            [
                'name' => '1080x1536',
                'width' => '1080',
                'height' => '1536',
            ],
            [
                'name' => '1080x2536',
                'width' => '1080',
                'height' => '2536',
            ],
            [
                'name' => '720x1280',
                'width' => '720',
                'height' => '1280',
            ],
            [
                'name' => '416x346',
                'width' => '416',
                'height' => '346',
            ],
            [
                'name' => '336x280',
                'width' => '336',
                'height' => '280',
            ],
            [
                'name' => '328x574',
                'width' => '328',
                'height' => '574',
            ]
        ];

        foreach ($videoSizes as $size) {
            VideoSize::create($size);
        }
    }
}
