// One email reply as the server sends it to the replies pages and the dashboard.
export type ReplyRow = {
    id: number;
    from: string;
    subject: string | null;
    snippet: string | null;
    received_at: string;
    category: string | null;
    category_key: string | null;
    summary: string | null;
    job: {
        id: number;
        title: string | null;
        company: string | null;
        stage: string;
        source: string;
        source_name: string;
    } | null;
    suggested_stage: string | null;
    suggested_closed_reason: string | null;
    suggested_step: string | null;
    web_url: string | null;
    provider_label: string | null;
    error: string | null;
    waiting: boolean;
    running: boolean;
};
