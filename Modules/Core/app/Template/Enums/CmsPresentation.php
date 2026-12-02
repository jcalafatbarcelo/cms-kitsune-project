<?php

namespace Modules\Core\Template\Enums;

enum CmsPresentation: string
{
    case PublicPageStandard = 'public.page.standard';
    case PublicNavigationMenu = 'public.navigation.menu';
    case PublicEmbedDefault = 'public.embed.default';
    case SystemAuthLogin = 'system.auth.login';
    case SystemAdminDashboard = 'system.admin.dashboard';
    case SystemAdminAudit = 'system.admin.audit';
    case SystemAdminPages = 'system.admin.pages';
    case SystemAdminPagesNew = 'system.admin.pages.new';
    case SystemAdminPagesEdit = 'system.admin.pages.edit';
    case SystemAdminMenus = 'system.admin.menus';
    case SystemAdminMenusNew = 'system.admin.menus.new';
    case SystemAdminMenusShow = 'system.admin.menus.show';
    case SystemAdminMedia = 'system.admin.media';
    case SystemAdminMediaNew = 'system.admin.media.new';
    case SystemAdminMediaEdit = 'system.admin.media.edit';
}
