<template>
    <Head :title="`${$t('Commands')} · ${project.name}`" />

    <ProjectShell
        :project="project"
        :active-deployment="activeDeployment"
        :deploy-options="deployOptions"
        current="commands"
        :reload-only="['runs']"
    >
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <!-- Run commands -->
            <AppCard
                class="xl:col-span-2"
                :title="$t('Run commands')"
                :description="
                    $t(
                        'In the live release of the site, without SSH. One command per line.',
                    )
                "
            >
                <form class="space-y-4" @submit.prevent="run">
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="snippet in snippets"
                            :key="snippet"
                            type="button"
                            class="rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs text-slate-700 transition hover:bg-slate-200"
                            @click="insert(snippet)"
                        >
                            {{ snippet }}
                        </button>
                    </div>

                    <div>
                        <textarea
                            ref="commands"
                            v-model="form.commands"
                            rows="7"
                            spellcheck="false"
                            class="form-control resize-y font-mono text-sm"
                            :class="{
                                'form-control-error': form.errors.commands,
                            }"
                            placeholder="php artisan db:seed --class=DemoSeeder --force"
                            @keydown.ctrl.enter.prevent="run"
                            @keydown.meta.enter.prevent="run"
                        />
                        <p v-if="form.errors.commands" class="form-error">
                            {{ form.errors.commands }}
                        </p>
                    </div>

                    <label class="flex items-start gap-3 text-sm">
                        <input
                            v-model="form.backup"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                        />
                        <span>
                            <span class="font-medium text-slate-900">{{
                                $t('Back up the database first')
                            }}</span>
                            <span class="block text-slate-500">{{
                                $t(
                                    'Recommended before seeders: if something goes wrong, restore it from the Backups tab.',
                                )
                            }}</span>
                        </span>
                    </label>

                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-xs text-slate-500">
                            {{ $t('Ctrl + Enter runs the commands.') }}
                        </p>
                        <AppButton
                            type="submit"
                            :icon="Play"
                            :loading="form.processing"
                            :disabled="!canRun"
                        >
                            {{ $t('Run') }}
                        </AppButton>
                    </div>

                    <p
                        v-if="!project.active_release"
                        class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800"
                    >
                        {{
                            $t('Nothing is live yet: deploy the project first.')
                        }}
                    </p>
                </form>
            </AppCard>

            <!-- How it works -->
            <AppCard :title="$t('How commands run')">
                <ul class="space-y-3 text-sm text-slate-600">
                    <li class="flex gap-2">
                        <FolderGit2
                            class="mt-0.5 size-4 shrink-0 text-slate-400"
                        />
                        <span>{{
                            $t(
                                'In the live release (current), with its .env and storage.',
                            )
                        }}</span>
                    </li>
                    <li class="flex gap-2">
                        <UserRound
                            class="mt-0.5 size-4 shrink-0 text-slate-400"
                        />
                        <span>{{
                            $t(
                                "As the site's user (:user), so the files they create stay writable for the site.",
                                { user: project.web_user || 'root' },
                            )
                        }}</span>
                    </li>
                    <li class="flex gap-2">
                        <Code class="mt-0.5 size-4 shrink-0 text-slate-400" />
                        <span>{{
                            $t(
                                '"php" and "composer" are the ones of the project (:php).',
                                { php: project.php_binary },
                            )
                        }}</span>
                    </li>
                    <li class="flex gap-2">
                        <TriangleAlert
                            class="mt-0.5 size-4 shrink-0 text-amber-500"
                        />
                        <span>{{
                            $t(
                                'No questions can be answered: in production add --force to db:seed and migrate. The first failing command stops the rest.',
                            )
                        }}</span>
                    </li>
                </ul>
            </AppCard>

            <!-- Recent runs -->
            <AppCard class="xl:col-span-3" :title="$t('Recent runs')">
                <EmptyState
                    v-if="runs.length === 0"
                    :icon="SquareTerminal"
                    :title="$t('No commands run yet')"
                    :description="
                        $t(
                            'The commands you run here are kept with their output.',
                        )
                    "
                />

                <ul v-else class="divide-y divide-slate-100">
                    <li
                        v-for="item in runs"
                        :key="item.id"
                        class="flex flex-wrap items-start justify-between gap-3 py-3"
                    >
                        <div class="min-w-0 flex-1">
                            <pre
                                class="overflow-x-auto font-mono text-xs whitespace-pre-wrap text-slate-800"
                                >{{ item.commands }}</pre>
                            <p
                                class="mt-1 flex flex-wrap gap-x-1.5 text-xs text-slate-500"
                            >
                                <span>#{{ item.id }}</span>
                                <span v-if="item.user">· {{ item.user }}</span>
                                <span :title="formatDateTime(item.created_at)"
                                    >· {{ timeAgo(item.created_at) }}</span
                                >
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <StatusBadge
                                :status="item.status"
                                :label="item.status_label"
                            />
                            <AppButton
                                variant="secondary"
                                size="sm"
                                :icon="RotateCcw"
                                @click="reuse(item)"
                            >
                                {{ $t('Use again') }}
                            </AppButton>
                            <AppButton
                                variant="secondary"
                                size="sm"
                                :icon="ScrollText"
                                :href="deploymentUrl(item.id)"
                            >
                                {{ $t('Output') }}
                            </AppButton>
                        </div>
                    </li>
                </ul>
            </AppCard>
        </div>
    </ProjectShell>
</template>

<script lang="ts">
import {
    Code,
    FolderGit2,
    Play,
    RotateCcw,
    ScrollText,
    SquareTerminal,
    TriangleAlert,
    UserRound,
} from '@lucide/vue';
import { Head, useForm } from '@inertiajs/vue3';
import type { PropType } from 'vue';
import { defineComponent, markRaw } from 'vue';
import AppButton from '@/components/buttons/AppButton.vue';
import AppCard from '@/components/general/AppCard.vue';
import EmptyState from '@/components/general/EmptyState.vue';
import StatusBadge from '@/components/general/StatusBadge.vue';
import ProjectShell from '@/components/modules/projects/ProjectShell.vue';
import deployments from '@/routes/deployments';
import projects from '@/routes/projects';
import type { Build, Card, Deployment, Project } from '@/types';
import { formatDateTime, timeAgo } from '@/utils/format';

type CommandRun = {
    id: number;
    status: string;
    status_label: string;
    commands: string;
    user: string | null;
    created_at: string;
};

/** Frequent commands: a click adds them to the box. */
const SNIPPETS = [
    'php artisan migrate:status',
    'php artisan db:seed --force',
    'php artisan db:seed --class=DatabaseSeeder --force',
    'php artisan optimize:clear',
    'php artisan about',
];

/**
 * Commands tab: commands typed here run in the live release, as the site's user, in the
 * queue like a deploy (the browser goes to their live log). Recent runs stay listed.
 */
export default defineComponent({
    name: 'ProjectsCommands',

    components: {
        AppButton,
        AppCard,
        Code,
        EmptyState,
        FolderGit2,
        Head,
        ProjectShell,
        StatusBadge,
        TriangleAlert,
        UserRound,
    },

    props: {
        project: { type: Object as PropType<Project>, required: true },
        activeDeployment: {
            type: Object as PropType<Deployment | null>,
            default: null,
        },
        deployOptions: {
            type: Object as PropType<{ strategies: Card[]; builds: Build[] }>,
            required: true,
        },
        runs: { type: Array as PropType<CommandRun[]>, required: true },
    },

    data() {
        return {
            form: useForm({ commands: '', backup: true }),
            snippets: SNIPPETS,
            Play: markRaw(Play),
            RotateCcw: markRaw(RotateCcw),
            ScrollText: markRaw(ScrollText),
            SquareTerminal: markRaw(SquareTerminal),
        };
    },

    computed: {
        canRun(): boolean {
            return (
                this.form.commands.trim() !== '' &&
                !!this.project.active_release &&
                !this.activeDeployment
            );
        },
    },

    methods: {
        formatDateTime,
        timeAgo,

        deploymentUrl(id: number): string {
            return deployments.show(id).url;
        },

        insert(snippet: string): void {
            const current = this.form.commands.replace(/\s+$/, '');
            this.form.commands = current ? `${current}\n${snippet}` : snippet;
            (this.$refs.commands as HTMLTextAreaElement | undefined)?.focus();
        },

        reuse(item: CommandRun): void {
            this.form.commands = item.commands;
            (this.$refs.commands as HTMLTextAreaElement | undefined)?.focus();
        },

        run(): void {
            if (!this.canRun || this.form.processing) {
                return;
            }

            this.form.post(projects.commands.store(this.project.id).url);
        },
    },
});
</script>
