/** Where to look for the code. A stranger's address reads the same as the owner's, so "if" stays in. */
export const codeSentTo = (
    email: string,
    reachesInbox: boolean,
    sure: boolean,
): string => {
    if (reachesInbox)
        return sure
            ? `We sent a 6-digit code to ${email}. It works for 10 minutes.`
            : `If ${email} belongs to this app, a 6-digit code is on its way. It works for 10 minutes.`;
    const code = sure
        ? `The code for ${email}`
        : `If ${email} belongs to this app, its code`;

    return `This app cannot send email yet. ${code} is in the terminal where the app runs. It works for 10 minutes.`;
};
