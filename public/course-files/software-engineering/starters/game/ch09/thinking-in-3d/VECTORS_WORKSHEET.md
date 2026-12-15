# Vectors worksheet: the delivery tricycle

Do this on paper or in this file, before you press Play. Show your working: an interviewer cares more about *how* you got a number than the number itself.
Units are metres (1 Unity unit = 1 metre). Up is y, so all these points are on flat ground (y = 0).

The tricycle waits at the Nkwen shop, at **A = (1, 0, 2)**. The next customer lives at **B = (7, 0, 10)**.

1. Write the arrow from A to B (B minus A).
   - Answer:

2. How long is that arrow? Use Pythagoras: length = square root of (x² + y² + z²).
   - Answer:

3. Normalise the arrow: what is the arrow with the same direction but length 1? Check that its length really is 1.
   - Answer:

4. The tricycle rides at 4 m/s. How many seconds does it take to reach B?
   - Answer:

5. How far does the tricycle move in ONE frame at 50 frames per second? At 25 frames per second?
   Then explain in one sentence why `speed * Time.deltaTime` makes the trip take the same time on a fast laptop and a slow one.
   - Answer:

6. A classmate writes this to ride diagonally:
   `transform.position += new Vector3(1, 0, 1) * speed * Time.deltaTime;`
   With `speed = 4`, does the tricycle really ride at 4 m/s? If not, how fast, and how would you fix the line?
   - Answer:

7. The tricycle turns to face east, so its forward arrow is the world's (1, 0, 0). The follow camera's offset is (0, 3, -6) **in the tricycle's local space**.
   Where is the camera compared with the tricycle, in world directions (north/south/east/west, up)?
   What changes if someone adds (0, 3, -6) in **world** space instead?
   - Answer:

8. Two customers call at once: C = (4, 0, -2) and D = (-3, 0, 6). Which one is closer to A? Use distances, not guesses.
   - Answer:

When you finish, check questions 1 to 5 with the VectorCheck script (see the README), and fix any mistakes. Write what you got wrong and why: that is the most useful line on this page.
