import { SeoHead } from '@/components/SeoHead';
import { useApp } from '@/hooks/useApp';
import { PublicLayout } from '@/layouts/PublicLayout';
import { AboutHero } from '@/components/about/AboutHero';
import { AboutSkills } from '@/components/about/AboutSkills';
import { AboutSoftSkills } from '@/components/about/AboutSoftSkills';
import { AboutEducation } from '@/components/about/AboutEducation';
import { AboutCareer } from '@/components/about/AboutCareer';
import { AboutOrganizations } from '@/components/about/AboutOrganizations';
import { AboutAchievements } from '@/components/about/AboutAchievements';

interface Profile { key: string; value_id: string | null; value_en: string | null; }
interface Education { id: number; institution: string; institution_en: string | null; degree: string | null; degree_en: string | null; field: string | null; field_en: string | null; gpa: string | null; start_date: string; end_date: string | null; description_id: string | null; description_en: string | null; activities_id: string | null; activities_en: string | null; logo: string | null; type: string; }
interface Career { id: number; company: string; company_en: string | null; position_id: string | null; position_en: string | null; start_date: string; end_date: string | null; description_en: string | null; description_id: string | null; logo: string | null; is_current: boolean; children: Career[]; }
interface Skill { id: number; name_id: string; name_en: string; icon: string | null; description_id?: string | null; description_en?: string | null; }
interface SkillCategory { id: number; name_en: string; name_id: string; skills: Skill[]; }
interface SoftSkill { id: number; name_id: string; name_en: string; description_id: string | null; description_en: string | null; icon: string | null; }
interface Achievement { id: number; title_en: string; title_id: string; description_en: string | null; description_id: string | null; date: string | null; type: string; }
interface Organization { id: number; name: string; name_en: string | null; role: string; role_en: string | null; start_date: string; end_date: string | null; description_id: string | null; description_en: string | null; logo: string | null; is_current: boolean; }
interface Props { profiles: Record<string, Profile>; educations: Education[]; careers: Career[]; skillCategories: SkillCategory[]; softSkills: SoftSkill[]; achievements: Achievement[]; organizations: Organization[]; }

export default function About({ profiles, educations, careers, skillCategories, softSkills, achievements, organizations }: Props) {
    const { lang, t } = useApp();
    const pv = (key: string) => lang === 'id' ? (profiles[key]?.value_id || profiles[key]?.value_en || '') : (profiles[key]?.value_en || profiles[key]?.value_id || '');

    const profileName = pv('name') || 'Reza Edi Saputra';
    const profileJobTitle = pv('title') || 'AI Engineer & Full-Stack Developer';
    const pageTitle = lang === 'id'
        ? `Tentang ${profileName} - ${profileJobTitle}`
        : `About ${profileName} - ${profileJobTitle}`;

    // JSON-LD Schema
    const skillsSchema = {
        "@type": "ProfilePage",
        "name": pageTitle,
        "description": pv('about_page_subtitle') || pv('about_page_bio') || pv('bio') || '',
        "mainEntity": {
            "@type": "Person",
            "name": profileName,
            "jobTitle": profileJobTitle,
            "knowsAbout": skillCategories.flatMap((cat) =>
                cat.skills.map((s) => s.name_en || s.name_id)
            ),
            "alumniOf": educations.map((e) => ({
                "@type": "CollegeOrUniversity",
                "name": lang === 'id' ? (e.institution || e.institution_en) : (e.institution_en || e.institution),
            })),
        },
    };

    return (
        <PublicLayout>
            <SeoHead
                title={pageTitle}
                description={pv('about_page_subtitle') || pv('about_page_bio') || pv('bio') || ''}
                type="profile"
                appendBrand={false}
                breadcrumbs={[
                    { name: t('Home', 'Beranda'), path: '/' },
                    { name: t('About', 'Tentang'), path: '/about' },
                ]}
                schemaMarkup={skillsSchema}
            />

            <AboutHero profiles={profiles} />
            <AboutSkills skillCategories={skillCategories} />
            <AboutSoftSkills softSkills={softSkills} />
            <AboutEducation educations={educations} />
            <AboutCareer careers={careers} />
            <AboutOrganizations organizations={organizations} />
            <AboutAchievements achievements={achievements} />
        </PublicLayout>
    );
}
