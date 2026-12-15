// Self-check for GameStateMachine. It runs on dotnetfiddle.net (.NET 10, Console):
// 1. Paste ALL of your GameStateMachine.cs first.
// 2. Paste ALL of this file BELOW it, then press Run.
// This file has no "using" lines on purpose, so the two files work as one.
public static class Program
{
    private static int failures;

    private static void Check(bool ok, string what)
    {
        System.Console.WriteLine((ok ? "PASS  " : "FAIL  ") + what);
        if (!ok) failures++;
    }

    public static void Main()
    {
        try
        {
            RunChecks();
        }
        catch (System.NotImplementedException e)
        {
            System.Console.WriteLine("STOP  " + e.Message + " is not written yet. Finish it, then run again.");
            return;
        }
        System.Console.WriteLine(failures == 0
            ? "All checks passed. Copy GameStateMachine.cs into Unity."
            : failures + " check(s) failed. Compare your code with the state diagram.");
    }

    private static void RunChecks()
    {
        var menu = MarketRush.Logic.GameState.Menu;
        var playing = MarketRush.Logic.GameState.Playing;
        var paused = MarketRush.Logic.GameState.Paused;
        var dayOver = MarketRush.Logic.GameState.DayOver;
        var all = new[] { menu, playing, paused, dayOver };

        // 1. The diagram has exactly 7 arrows, and no state "moves" to itself.
        int arrows = 0;
        foreach (var from in all)
            foreach (var to in all)
                if (MarketRush.Logic.GameStateMachine.CanMove(from, to)) arrows++;
        Check(arrows == 7, "the machine allows exactly 7 moves (found " + arrows + ")");
        foreach (var s in all)
            Check(!MarketRush.Logic.GameStateMachine.CanMove(s, s), s + " cannot move to itself");

        // 2. A normal game: menu, play, pause, resume, day over, next day, day over, menu.
        var sm = new MarketRush.Logic.GameStateMachine();
        Check(sm.Current == menu, "a new machine starts on the Menu");
        int raised = 0;
        sm.Changed += (from, to) => raised++;
        bool allOk = sm.TryChange(playing) && sm.TryChange(paused) && sm.TryChange(playing)
                     && sm.TryChange(dayOver) && sm.TryChange(playing) && sm.TryChange(dayOver)
                     && sm.TryChange(menu);
        Check(allOk, "a normal game from the menu back to the menu is allowed");
        Check(raised == 7, "Changed was raised once per move (counted " + raised + ")");

        // 3. Refused moves change nothing and stay quiet.
        var sm2 = new MarketRush.Logic.GameStateMachine();
        int raised2 = 0;
        sm2.Changed += (from, to) => raised2++;
        Check(!sm2.TryChange(paused), "you cannot pause from the Menu");
        Check(sm2.Current == menu, "after a refused move the state is still Menu");
        Check(raised2 == 0, "a refused move does not raise Changed");

        // 4. Changed tells listeners where we came from and where we went.
        var sm3 = new MarketRush.Logic.GameStateMachine();
        var seenFrom = dayOver;
        var seenTo = dayOver;
        sm3.Changed += (from, to) => { seenFrom = from; seenTo = to; };
        sm3.TryChange(playing);
        Check(seenFrom == menu && seenTo == playing, "Changed sends (Menu, Playing) for the first move");
    }
}
